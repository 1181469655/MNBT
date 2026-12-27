#!/usr/bin/env python3
# coding: utf-8

import hashlib
import hmac
import json
import logging
import logging.handlers
import os
import re
import secrets
import sqlite3
import sys
import threading
import time
import urllib.error
import urllib.request
from concurrent.futures import ThreadPoolExecutor, as_completed
from datetime import datetime
from urllib.parse import urlparse
from stats_collector import init_stats_db, collect_site_stats

try:
    import ahocorasick  # pyahocorasick（MIT），有 C 扩展时优先使用
except ImportError:
    ahocorasick = None


BASE_DIR = os.path.dirname(os.path.abspath(__file__))
CONFIG_PATH = os.path.join(BASE_DIR, "config.json")
INDEX_DB_PATH = os.path.join(BASE_DIR, "file_index.db")
WORDS_CACHE_PATH = os.path.join(BASE_DIR, "hostsec_words.json")
WORKER_LOG_PATH = os.path.join(BASE_DIR, "worker.log")

_logger = None
_log_lock = threading.Lock()

SCAN_THREAD_COUNT = min(8, max(2, (os.cpu_count() or 4)))
SCAN_BATCH_SIZE = 50
SCAN_PROGRESS_INTERVAL = 5
MAX_SCAN_MEMORY_MB = 512


def get_logger():
    global _logger
    if _logger is not None:
        return _logger
    logger = logging.getLogger("mnbt_worker")
    logger.setLevel(logging.DEBUG)
    logger.propagate = True
    root_logger = logging.getLogger()
    if not root_logger.handlers:
        try:
            handler = logging.handlers.RotatingFileHandler(
                WORKER_LOG_PATH,
                maxBytes=10 * 1024 * 1024,
                backupCount=5,
                encoding="utf-8",
            )
        except OSError:
            handler = logging.StreamHandler(sys.stdout)
        config = {}
        try:
            if os.path.exists(CONFIG_PATH):
                with open(CONFIG_PATH, "r", encoding="utf-8") as handle:
                    config = json.load(handle)
        except Exception:
            pass
        level_name = (config.get("log_level") or "INFO").upper()
        level_map = {
            "DEBUG": logging.DEBUG,
            "INFO": logging.INFO,
            "WARNING": logging.WARNING,
            "ERROR": logging.ERROR,
        }
        handler.setLevel(level_map.get(level_name, logging.INFO))
        fmt = logging.Formatter(
            "%(asctime)s [%(levelname)s] %(message)s",
            datefmt="%Y-%m-%d %H:%M:%S",
        )
        handler.setFormatter(fmt)
        root_logger.addHandler(handler)
        root_logger.setLevel(logging.DEBUG)
    _logger = logger
    return logger


class _StdoutToLogger:
    def __init__(self, level=logging.INFO):
        self.level = level
        self._buf = ""

    def write(self, msg):
        if not isinstance(msg, str):
            msg = str(msg)
        self._buf += msg
        while "\n" in self._buf:
            line, self._buf = self._buf.split("\n", 1)
            if line.strip():
                logging.getLogger("stdout").log(self.level, line)

    def flush(self):
        if self._buf.strip():
            logging.getLogger("stdout").log(self.level, self._buf)
            self._buf = ""


def log_debug(msg, *args):
    get_logger().debug(msg, *args)


def log_info(msg, *args, **kwargs):
    get_logger().info(msg, *args, **kwargs)


def log_warn(msg, *args, **kwargs):
    get_logger().warning(msg, *args, **kwargs)


def log_error(msg, *args, **kwargs):
    get_logger().error(msg, *args, **kwargs)


def setup_worker_log():
    get_logger()
    sys.stdout = _StdoutToLogger(logging.INFO)
    sys.stderr = _StdoutToLogger(logging.ERROR)
    log_info("worker 日志系统已初始化完成，日志文件：%s", WORKER_LOG_PATH)

# 默认文本扩展名
TEXT_EXTENSIONS = {
    ".php", ".html", ".htm", ".js", ".css", ".txt", ".json", ".md",
    ".xml", ".vue", ".tpl", ".ini", ".conf", ".yml", ".yaml"
}

# 默认跳过目录
DEFAULT_SKIP_DIRS = {"cache", "runtime", "logs", ".git", "node_modules", "vendor", "__pycache__"}

# 默认跳过后缀
DEFAULT_SKIP_EXTS = {".jpg", ".png", ".gif", ".webp", ".mp4", ".zip", ".rar", ".7z", ".pdf", ".woff", ".ttf", ".mp3", ".avi", ".mov"}


def now_text():
    return datetime.now().strftime("%Y-%m-%d %H:%M:%S")


def load_config():
    with open(CONFIG_PATH, "r", encoding="utf-8") as handle:
        return json.load(handle)


def body_hash(body):
    return hashlib.sha256(body).hexdigest()


def signing_key(platform_secret, node_secret):
    return hmac.new(
        platform_secret.encode("utf-8"),
        node_secret.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()


def signature(method, path, body, platform_secret, node_secret, timestamp, nonce):
    canonical = "\n".join([
        method.upper(),
        path,
        body_hash(body),
        str(timestamp),
        nonce,
    ])
    return hmac.new(
        signing_key(platform_secret, node_secret).encode("utf-8"),
        canonical.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()


def signed_post(config, action, payload):
    url = config.get("mnbt_url", "").rstrip("/") + "/api/node.php?act=" + action
    log_debug("signed_post 开始请求 %s -> %s", action, url)
    parsed = urlparse(url)
    path = parsed.path + ("?" + parsed.query if parsed.query else "")
    body = json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
    timestamp = int(time.time())
    nonce = secrets.token_hex(12)
    headers = {
        "Content-Type": "application/json",
        "X-MNBT-Node": config.get("node_id", ""),
        "X-MNBT-Time": str(timestamp),
        "X-MNBT-Nonce": nonce,
        "X-MNBT-Sign": signature(
            "POST",
            path,
            body,
            config.get("platform_secret", ""),
            config.get("node_secret", ""),
            timestamp,
            nonce,
        ),
    }
    request = urllib.request.Request(url, data=body, headers=headers, method="POST")
    try:
        with urllib.request.urlopen(request, timeout=5) as response:
            data = response.read().decode("utf-8")
        log_debug("signed_post %s 成功", action)
        return json.loads(data)
    except Exception as e:
        log_error("signed_post %s 失败: %s", action, e)
        raise


def heartbeat(config):
    return signed_post(config, "heartbeat", {
        "node_name": config.get("node_name", ""),
        "version": config.get("version", "0.1.0"),
        "capabilities": config.get("capabilities", []),
    })


def get_hostsec_words(config):
    """从 MNBT 获取主机安全词库（按版本缓存到本地，避免每任务传全量词表）"""
    local_version = ""
    try:
        if os.path.exists(WORDS_CACHE_PATH):
            with open(WORDS_CACHE_PATH, "r", encoding="utf-8") as handle:
                local_version = str(json.load(handle).get("version", ""))
    except Exception:
        pass
    try:
        response = signed_post(config, "get_words", {"version": local_version})
        if not response.get("success"):
            raise ValueError("get_words 返回失败")
        payload = response.get("data") or {}
        words = payload.get("words")
        if words is None:
            # 老版本服务端没有 get_words 动作：用本地缓存兜底
            if os.path.exists(WORDS_CACHE_PATH):
                with open(WORDS_CACHE_PATH, "r", encoding="utf-8") as handle:
                    return json.load(handle).get("words", [])
            return []
        if str(payload.get("version", "")) != local_version:
            with open(WORDS_CACHE_PATH, "w", encoding="utf-8") as handle:
                json.dump(payload, handle, ensure_ascii=False)
        return words
    except Exception as e:
        print(now_text(), "获取主机安全词库失败：", e, file=sys.stderr)
        if os.path.exists(WORDS_CACHE_PATH):
            try:
                with open(WORDS_CACHE_PATH, "r", encoding="utf-8") as handle:
                    return json.load(handle).get("words", [])
            except Exception:
                pass
        return []


def pull_task(config):
    response = signed_post(config, "pull_task", {})
    if not response.get("success"):
        return None
    return (response.get("data") or {}).get("task")


def report_result(config, task_id, status, result=None, error=""):
    return signed_post(config, "report_result", {
        "task_id": task_id,
        "status": status,
        "result": result or {},
        "error": error,
    })


# ==================== 文件索引数据库 ====================

def init_index_db():
    """初始化文件索引 SQLite 数据库"""
    conn = sqlite3.connect(INDEX_DB_PATH)
    conn.execute("PRAGMA journal_mode=WAL")
    cursor = conn.cursor()
    cursor.execute("""
        CREATE TABLE IF NOT EXISTS file_index (
            path TEXT PRIMARY KEY NOT NULL,
            size INTEGER NOT NULL,
            mtime REAL NOT NULL,
            fingerprint TEXT NOT NULL,
            last_scanned REAL NOT NULL,
            scan_mode TEXT NOT NULL
        )
    """)
    cursor.execute("CREATE INDEX IF NOT EXISTS idx_fingerprint ON file_index(fingerprint)")
    cursor.execute("CREATE INDEX IF NOT EXISTS idx_mtime ON file_index(mtime)")
    conn.commit()
    conn.close()


def get_index_conn():
    """获取索引数据库连接"""
    conn = sqlite3.connect(INDEX_DB_PATH)
    conn.execute("PRAGMA journal_mode=WAL")
    return conn


def compute_file_fingerprint(path):
    """计算文件指纹: path + size + mtime + sha256"""
    try:
        stat_info = os.stat(path)
        size = stat_info.st_size
        mtime = stat_info.st_mtime

        # 先快速检查 size + mtime，避免频繁计算 sha256
        fast_hash = f"{path}|{size}|{mtime}"

        # 对于小文件才计算 sha256（避免大文件拖慢扫描）
        if size < 1024 * 1024:  # 1MB 以下才算 sha256
            sha256 = hashlib.sha256()
            with open(path, "rb") as f:
                for chunk in iter(lambda: f.read(8192), b""):
                    sha256.update(chunk)
            return f"{fast_hash}|{sha256.hexdigest()}"
        else:
            return f"{fast_hash}|{size}"
    except OSError:
        return None


def get_file_index(path):
    """获取文件的索引记录"""
    conn = get_index_conn()
    cursor = conn.cursor()
    cursor.execute("SELECT size, mtime, fingerprint, last_scanned, scan_mode FROM file_index WHERE path = ?", (path,))
    row = cursor.fetchone()
    conn.close()
    if row:
        return {
            "size": row[0],
            "mtime": row[1],
            "fingerprint": row[2],
            "last_scanned": row[3],
            "scan_mode": row[4],
        }
    return None


def update_file_index(path, scan_mode="incremental"):
    """更新文件索引"""
    fingerprint = compute_file_fingerprint(path)
    if not fingerprint:
        return False

    stat_info = os.stat(path)
    now = time.time()

    conn = get_index_conn()
    cursor = conn.cursor()
    cursor.execute("""
        INSERT OR REPLACE INTO file_index (path, size, mtime, fingerprint, last_scanned, scan_mode)
        VALUES (?, ?, ?, ?, ?, ?)
    """, (path, stat_info.st_size, stat_info.st_mtime, fingerprint, now, scan_mode))
    conn.commit()
    conn.close()
    return True


def delete_file_index(path):
    """删除文件索引"""
    conn = get_index_conn()
    cursor = conn.cursor()
    cursor.execute("DELETE FROM file_index WHERE path = ?", (path,))
    conn.commit()
    conn.close()


def clean_orphaned_index(root):
    """清理索引中不存在的文件记录"""
    conn = get_index_conn()
    cursor = conn.cursor()
    cursor.execute("SELECT path FROM file_index")
    rows = cursor.fetchall()
    deleted = 0
    for (path,) in rows:
        if not os.path.exists(path):
            cursor.execute("DELETE FROM file_index WHERE path = ?", (path,))
            deleted += 1
    conn.commit()
    conn.close()
    return deleted


# ==================== 扫描逻辑 ====================

def safe_join(root, relative):
    root = os.path.abspath(root)
    target = os.path.abspath(os.path.join(root, relative.lstrip("/")))
    root_norm = os.path.abspath(root).rstrip(os.sep) or os.sep
    if target != root_norm and not target.startswith(root_norm + os.sep):
        raise ValueError("文件路径超出扫描根目录范围")
    return target


def parse_skip_dirs(skip_dirs_str):
    """解析跳过目录字符串"""
    if not skip_dirs_str:
        return DEFAULT_SKIP_DIRS.copy()
    dirs = [d.strip() for d in skip_dirs_str.split(",") if d.strip()]
    return set(dirs) or DEFAULT_SKIP_DIRS.copy()


def parse_skip_exts(skip_exts_str):
    """解析跳过后缀字符串"""
    if not skip_exts_str:
        return DEFAULT_SKIP_EXTS.copy()
    exts = [e.strip().lower() for e in skip_exts_str.split(",") if e.strip()]
    exts = [e if e.startswith(".") else "." + e for e in exts]
    return set(exts) or DEFAULT_SKIP_EXTS.copy()


_FULLWIDTH_ASCII = {chr(0xFF01 + i): chr(0x21 + i) for i in range(0x5E)}
_FULLWIDTH_ASCII["\u3000"] = " "
_INVISIBLE = set("\u200b\u200c\u200d\u200e\u200f\ufeff")


def normalize_text(text):
    """与服务端 WordService::normalize 一致：全角转半角、去空白/零宽字符、统一小写。
    返回 (归一化文本, 归一化索引 -> 原文索引) 以便截取原文上下文。"""
    out = []
    mapping = []
    for i, ch in enumerate(text):
        ch = _FULLWIDTH_ASCII.get(ch, ch)
        if ch.isspace() or ch in _INVISIBLE:
            continue
        out.append(ch.lower())
        mapping.append(i)
    return "".join(out), mapping


class WordMatcher:
    """Aho-Corasick 匹配器；无 pyahocorasick 时用简单 trie 兜底。
    词条格式：{"w": 归一化词, "c": 分类, "l": 等级}"""

    def __init__(self, words):
        self.words = []
        seen = set()
        for item in words or []:
            if not isinstance(item, dict):
                continue
            word = normalize_text(str(item.get("w", "")))[0]
            if not word or word in seen:
                continue
            seen.add(word)
            self.words.append((word, str(item.get("c", "")), max(1, min(4, int(item.get("l", 1))))))
        self._ac = None
        self._trie = None
        if ahocorasick is not None:
            try:
                auto = ahocorasick.Automaton()
                for idx, (word, _c, _l) in enumerate(self.words):
                    auto.add_word(word, idx)
                auto.make_automaton()
                self._ac = auto
            except Exception:
                self._ac = None
        if self._ac is None:
            self._trie = {}
            for idx, (word, _c, _l) in enumerate(self.words):
                node = self._trie
                for ch in word:
                    node = node.setdefault(ch, {})
                node["\x00idx"] = idx

    def scan(self, text):
        """返回 [(起始位置, 长度, 分类, 等级)]，位置是原文下标"""
        normalized, mapping = normalize_text(text)
        found = []
        if not normalized or not mapping:
            return found
        if self._ac is not None:
            for end_idx, word_idx in self._ac.iter(normalized):
                word = self.words[word_idx][0]
                start = end_idx - len(word) + 1
                if 0 <= start < len(mapping):
                    found.append((mapping[start], len(word), self.words[word_idx][1], self.words[word_idx][2]))
        else:
            for start in range(len(normalized)):
                node = self._trie
                for pos in range(start, len(normalized)):
                    node = node.get(normalized[pos])
                    if node is None:
                        break
                    if "\x00idx" in node:
                        word_idx = node["\x00idx"]
                        found.append((mapping[start], pos - start + 1,
                                      self.words[word_idx][1], self.words[word_idx][2]))
        # 同一位置同等级只保留一次，避免词库里包含关系造成刷屏
        uniq = set()
        result = []
        for item in found:
            key = (item[0], item[3])
            if key in uniq:
                continue
            uniq.add(key)
            result.append(item)
        return result


def iter_scan_files(root, max_file_size, skip_dirs=None, skip_exts=None):
    """遍历需要扫描的文件"""
    if skip_dirs is None:
        skip_dirs = DEFAULT_SKIP_DIRS.copy()
    if skip_exts is None:
        skip_exts = DEFAULT_SKIP_EXTS.copy()

    for current_root, dirs, files in os.walk(root):
        # 过滤跳过的目录
        dirs[:] = [item for item in dirs if item not in skip_dirs and not item.startswith(".")]

        for filename in files:
            ext = os.path.splitext(filename)[1].lower()
            if ext in skip_exts:
                continue
            path = os.path.join(current_root, filename)
            try:
                if os.path.getsize(path) > max_file_size:
                    continue
                yield path
            except OSError:
                continue


def should_scan_file(path, scan_changed_only=True, scan_mode="incremental"):
    """判断文件是否需要扫描"""
    if not scan_changed_only:
        return True

    # 检查索引
    index = get_file_index(path)
    if not index:
        return True  # 新文件，需要扫描

    # 检查文件是否变化
    current_fingerprint = compute_file_fingerprint(path)
    if not current_fingerprint:
        return False

    if current_fingerprint != index["fingerprint"]:
        return True  # 文件已修改，需要扫描

    return False  # 文件未变化，跳过


def excerpt_for_line(line, keyword, width=80):
    index = line.find(keyword)
    if index < 0:
        return line[:width]
    start = max(0, index - width // 2)
    end = min(len(line), index + len(keyword) + width // 2)
    return line[start:end].strip()


def scan_single_file(path, root, matcher, domain, category_level, max_matches, scan_mode, _match_lock, _matches, stop_event):
    """单文件扫描（线程池调用），返回 (path, file_matches, error)"""
    if stop_event.is_set():
        return path, [], None
    try:
        file_matches = []
        relative_path = os.path.relpath(path, root)
        with open(path, "r", encoding="utf-8", errors="ignore") as handle:
            for line_no, line in enumerate(handle, 1):
                if stop_event.is_set():
                    break
                for start, length, category, level in matcher.scan(line):
                    keyword = line[start:start + length]
                    left = max(0, start - 40)
                    right = min(len(line), start + length + 40)
                    file_matches.append({
                        "site": domain,
                        "type": "file",
                        "path": relative_path,
                        "line": line_no,
                        "keyword": keyword,
                        "category": category,
                        "level": level,
                        "excerpt": line[left:right].strip(),
                    })
                    if len(file_matches) >= max_matches:
                        break
                if len(file_matches) >= max_matches:
                    break
        try:
            update_file_index(path, scan_mode)
        except Exception:
            pass
        return path, file_matches, None
    except Exception as e:
        return path, [], str(e)


def collect_scan_files(root, max_file_size, skip_dirs, skip_exts,
                       scan_changed_only, scan_mode):
    """收集所有需要扫描的文件路径列表"""
    all_files = []
    skipped_index = 0
    for path in iter_scan_files(root, max_file_size, skip_dirs, skip_exts):
        if not should_scan_file(path, scan_changed_only, scan_mode):
            skipped_index += 1
            continue
        all_files.append(path)
    log_info("扫描文件收集完成：待扫描 %d 个，索引跳过 %d 个", len(all_files), skipped_index)
    return all_files


def hostsec_scan(domain, site_dir, words, max_file_size, max_matches,
                 skip_dirs=None, skip_exts=None, scan_changed_only=False,
                 scan_mode="full", thread_count=None):
    """按域名审查站点根目录：返回带分类/等级的命中记录"""
    root = os.path.abspath(site_dir)
    matcher = WordMatcher(words)
    if not matcher.words:
        raise ValueError("词库列表为空")
    if not os.path.isdir(root):
        raise ValueError("站点目录不存在：" + root)

    if thread_count is None:
        thread_count = SCAN_THREAD_COUNT

    log_info("开始域名检查：domain=%s, root=%s, 线程数=%d, 词条=%d个, max_matches=%d",
             domain, root, thread_count, len(matcher.words), max_matches)

    start_time = time.time()
    all_files = collect_scan_files(root, max_file_size, skip_dirs, skip_exts,
                                   scan_changed_only, scan_mode)
    total_files = len(all_files)
    if total_files == 0:
        return {
            "site": domain,
            "summary": {
                "scanned_files": 0, "scanned_rows": 0, "matches": 0,
                "finished_at": now_text(), "scan_mode": scan_mode,
                "duration_sec": 0, "thread_count": thread_count, "total_files": 0,
            },
            "matches": [],
        }

    matches = []
    match_lock = threading.Lock()
    stop_event = threading.Event()
    scanned_count = 0
    error_count = 0
    last_progress_time = 0

    def on_file_done(_path, _file_matches):
        nonlocal scanned_count, error_count, last_progress_time
        with match_lock:
            scanned_count += 1
            if _file_matches and len(matches) < max_matches:
                matches.extend(_file_matches[:max_matches - len(matches)])
                if len(matches) >= max_matches:
                    stop_event.set()
                    log_info("命中数已达上限 %d，停止扫描", max_matches)
            now = time.time()
            if now - last_progress_time >= SCAN_PROGRESS_INTERVAL:
                last_progress_time = now
                pct = (scanned_count / total_files) * 100 if total_files else 0
                log_info("检查进度：%d/%d (%.1f%%), 当前命中 %d 条", scanned_count, total_files, pct, len(matches))

    thread_count = min(thread_count, max(1, total_files))
    with ThreadPoolExecutor(max_workers=thread_count, thread_name_prefix="hostsec") as executor:
        future_map = {executor.submit(
            scan_single_file, path, root, matcher, domain, {}, max_matches,
            scan_mode, match_lock, matches, stop_event
        ): path for path in all_files}
        for future in as_completed(future_map):
            path = future_map[future]
            try:
                fpath, file_matches, err = future.result()
                if err:
                    error_count += 1
                    log_warn("文件扫描出错 %s: %s", path, err)
                on_file_done(fpath, file_matches)
            except Exception as e:
                error_count += 1
                log_error("扫描任务异常 %s: %s", path, e)
            if stop_event.is_set():
                for f in future_map:
                    f.cancel()
                break

    duration = time.time() - start_time
    speed = scanned_count / duration if duration > 0 else 0
    log_info("域名检查完成：文件 %d 个，出错 %d 个，命中 %d 条，耗时 %.1f 秒",
             scanned_count, error_count, len(matches), duration)
    return {
        "site": domain,
        "summary": {
            "scanned_files": scanned_count,
            "scanned_rows": 0,
            "matches": len(matches),
            "finished_at": now_text(),
            "scan_mode": scan_mode,
            "duration_sec": round(duration, 2),
            "thread_count": thread_count,
            "total_files": total_files,
            "error_count": error_count,
            "truncated": len(matches) >= max_matches,
            "speed_files_per_sec": round(speed, 2),
        },
        "matches": matches,
    }


# ==================== 任务执行 ====================

def execute_task(task, config):
    """执行任务（主机安全只接受服务端下发的域名检查任务）"""
    action = task.get("action")
    payload = task.get("payload") or {}

    if action == "ping":
        return {"message": "pong", "time": now_text()}

    if action == "domain_scan":
        domain = str(payload.get("domain") or payload.get("site") or "")
        site_dir = str(payload.get("site_dir") or "")
        if not domain or not site_dir:
            raise ValueError("domain_scan 缺少域名或站点目录")
        words = payload.get("keywords")
        if words is None:
            words = get_hostsec_words(config)
        return hostsec_scan(
            domain=domain,
            site_dir=site_dir,
            words=words,
            max_file_size=int(payload.get("max_file_size", 5 * 1024 * 1024)),
            max_matches=int(payload.get("max_matches", 1000)),
            skip_dirs=parse_skip_dirs(payload.get("skip_dirs")),
            skip_exts=parse_skip_exts(payload.get("skip_exts")),
            scan_changed_only=bool(payload.get("scan_changed_only", False)),
            scan_mode=payload.get("scan_mode", "full"),
        )

    raise ValueError("不支持的任务类型：" + str(action))


def run_once(config):
    """执行一次完整的工作周期"""
    log_info("====== 开始工作周期 ======")
    log_info("步骤1: heartbeat")
    try:
        heartbeat(config)
        log_info("heartbeat 成功")
    except Exception as exc:
        log_warn("heartbeat 失败（继续）：%s", exc)

    log_info("步骤2: collect_site_stats")
    try:
        collect_site_stats(config)
        log_info("collect_site_stats 完成")
    except Exception as exc:
        log_error("collect_site_stats 异常：%s", exc, exc_info=True)

    log_info("步骤3: pull_task（域名检查由服务端按域名下发，不再自动全盘扫描）")
    try:
        task = pull_task(config)
        log_debug("pull_task 成功")
    except Exception as exc:
        log_warn("pull_task 失败（跳过）：%s", exc)
        log_info("====== 工作周期结束 ======")
        return
    if not task:
        log_info("无待执行任务")
        log_info("====== 工作周期结束 ======")
        return

    task_id = task.get("task_id")
    log_info("步骤4: 执行任务 %s (action=%s)", task_id, task.get("action"))
    try:
        result = execute_task(task, config)
        report_result(config, task_id, "success", result)
        log_info("任务 %s 执行成功", task_id)
    except Exception as exc:
        report_result(config, task_id, "failed", {}, str(exc))
        log_error("任务 %s 执行失败: %s", task_id, exc, exc_info=True)

    log_info("====== 工作周期结束 ======")


def main():
    once = "--once" in sys.argv

    setup_worker_log()

    log_info("====== worker.py 启动 ======")
    log_info("参数: %s", sys.argv)

    log_info("初始化索引数据库...")
    init_index_db()
    log_info("初始化站点统计数据库...")
    init_stats_db()

    log_info("加载配置...")
    config = load_config()
    log_info("配置加载完成, mnbt_url=%s, node_id=%s",
             config.get("mnbt_url", ""), config.get("node_id", ""))

    while True:
        try:
            run_once(config)
        except (urllib.error.URLError, TimeoutError, ValueError, OSError, json.JSONDecodeError, KeyError) as exc:
            log_error("工作进程异常：%s", exc, exc_info=True)
        except Exception as exc:
            log_error("工作进程未预期异常：%s", exc, exc_info=True)
        if once:
            break
        time.sleep(int(config.get("interval_seconds", 10)))

    log_info("====== worker.py 退出 ======")


if __name__ == "__main__":
    main()