<?php
//MySQL / SQLite 统一数据库操作类（R9：单一 PDO 实现）
if(!defined('IN_CRONLITE'))exit();

class DB {
	/** @var \PDO|null 数据库连接 */
	var $link = null;
	/** @var \PDOStatement|false|null 最近一次写操作/查询语句，供 affected() 取 rowCount */
	var $result = null;
	/** @var int 最近一次数据库错误码（兼容旧 DB 属性） */
	var $errno = 0;
	/** @var string 最近一次数据库错误文本（兼容旧 DB 属性） */
	var $error = '';

	function __construct($db_host, $db_user = null, $db_pass = null, $db_name = null, $db_port = null){
		if (defined('SQLITE')) {
			// SQLite 模式：第一个参数是 sqlite 文件名（沿用旧语义）
			$dsn = 'sqlite:' . ROOT . 'includes/sqlite/' . $db_host . '.db';
			try {
				$this->link = new PDO($dsn, null, null, [
					PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT,
					PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
				]);
			} catch (Throwable $e) {
				die('Connection Sqlite failed: ' . $e->getMessage());
			}
			if (!$this->link) die('Connection Sqlite failed.\n');
			return true;
		}

		$port = (int)$db_port > 0 ? (int)$db_port : 3306;
		try {
			if (class_exists('MNBT\\Database\\Connection')) {
				$this->link = \MNBT\Database\Connection::pdo([
					'host' => $db_host,
					'user' => $db_user,
					'pwd' => $db_pass,
					'dbname' => $db_name,
					'port' => $port,
				]);
			} else {
				if (!class_exists(PDO::class) || !extension_loaded('pdo_mysql')) {
					die('服务器未启用 pdo_mysql 扩展，无法初始化数据库操作类');
				}
				$dsn = 'mysql:host=' . $db_host . ';port=' . $port . ';dbname=' . $db_name . ';charset=utf8';
				$this->link = new PDO($dsn, $db_user, $db_pass, [
					PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT,
					PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
					PDO::ATTR_EMULATE_PREPARES => false,
					PDO::ATTR_STRINGIFY_FETCHES => true,
				]);
				$this->link->query("set sql_mode = ''");
			}
		} catch (Throwable $e) {
			die('Connect Error (' . (int)$e->getCode() . ') ' . $e->getMessage());
		}
		if (!$this->link) die('Connect Error');
		return true;
	}

	/** 清理/记录最近错误 */
	private function clearError(){
		$this->errno = 0;
		$this->error = '';
	}
	private function setError($errno, $message){
		$this->errno = (int)$errno;
		$this->error = (string)$message;
	}
	private function captureError($source){
		$errno = 0;
		$msg = '';
		if (is_object($source) && method_exists($source, 'errorInfo')) {
			try {
				$info = $source->errorInfo();
			} catch (Throwable $e) {
				$info = null;
			}
			if (is_array($info)) {
				if (isset($info[1]) && $info[1] !== null) $errno = (int)$info[1];
				if (isset($info[2]) && $info[2] !== null) $msg = (string)$info[2];
				if ($msg === '' && isset($info[0]) && $info[0] !== null && $info[0] !== '00000') {
					$msg = (string)$info[0];
				}
			}
		}
		if ($msg === '') $msg = '数据库操作失败';
		$this->setError($errno, $msg);
	}
	private function captureException($e){
		$errno = 0;
		$msg = $e->getMessage();
		if ($e instanceof PDOException) {
			$info = $e->errorInfo;
			if (is_array($info)) {
				if (isset($info[1]) && $info[1] !== null) $errno = (int)$info[1];
				if (isset($info[2]) && $info[2] !== null && $info[2] !== '') $msg = (string)$info[2];
			}
		} elseif (is_numeric($e->getCode())) {
			$errno = (int)$e->getCode();
		}
		$this->setError($errno, $msg);
	}

	/** 绑定参数（int 用 PARAM_INT，null 用 PARAM_NULL，其余按字符串）并执行 */
	private function bindAndExecute($stmt, $params){
		$params = is_array($params) ? $params : [];
		$isList = array_is_list($params);
		foreach ($params as $k => $v) {
			if ($isList) {
				$key = $k + 1;
			} elseif (is_int($k)) {
				$key = $k;
			} else {
				$ks = (string)$k;
				$key = ($ks !== '' && $ks[0] === ':') ? $ks : ':' . $ks;
			}
			if ($v === null) {
				$type = PDO::PARAM_NULL;
				$bindVal = null;
			} elseif (is_bool($v)) {
				$type = PDO::PARAM_INT;
				$bindVal = $v ? 1 : 0;
			} elseif (is_int($v)) {
				$type = PDO::PARAM_INT;
				$bindVal = $v;
			} elseif (is_scalar($v)) {
				$type = PDO::PARAM_STR;
				$bindVal = (string)$v;
			} elseif (is_object($v) && method_exists($v, '__toString')) {
				$type = PDO::PARAM_STR;
				$bindVal = (string)$v;
			} else {
				$type = PDO::PARAM_STR;
				$bindVal = '';
			}
			try {
				$ok = $stmt->bindValue($key, $bindVal, $type);
			} catch (Throwable $e) {
				$this->captureException($e);
				return false;
			}
			if (!$ok) {
				$this->captureError($stmt);
				return false;
			}
		}
		try {
			$ok = $stmt->execute();
		} catch (Throwable $e) {
			$this->captureException($e);
			return false;
		}
		if (!$ok) {
			$this->captureError($stmt);
			return false;
		}
		return true;
	}

	private function prepareInternal($sql, $params = []){
		if (!$this->link instanceof PDO) {
			$this->setError(0, '数据库连接未初始化');
			return false;
		}
		try {
			$stmt = $this->link->prepare($sql);
		} catch (Throwable $e) {
			$this->captureException($e);
			return false;
		}
		if (!$stmt) {
			$this->captureError($this->link);
			return false;
		}
		if (!$this->bindAndExecute($stmt, $params)) return false;
		$this->clearError();
		return $stmt;
	}

	function fetch($q){
		if ($q instanceof PDOStatement) return $q->fetch(PDO::FETCH_ASSOC);
		return false;
	}
	function get_row($q){
		$sth = $this->query($q);
		if (!$sth instanceof PDOStatement) return false;
		$row = $sth->fetch(PDO::FETCH_ASSOC);
		$sth->closeCursor();
		return $row;
	}
	function count($q){
		$sth = $this->query($q);
		if (!$sth instanceof PDOStatement) return false;
		$count = $sth->fetchColumn();
		$sth->closeCursor();
		return $count;
	}
	function query($q){
		if (!$this->link instanceof PDO) {
			$this->setError(0, '数据库连接未初始化');
			$this->result = false;
			return false;
		}
		try {
			$stmt = $this->link->query($q);
		} catch (Throwable $e) {
			$this->captureException($e);
			$this->result = false;
			return false;
		}
		if ($stmt === false) {
			$this->captureError($this->link);
			$this->result = false;
			return false;
		}
		$this->clearError();
		$this->result = $stmt;
		return $stmt;
	}
	function query_multi($q){
		$sql = (string)$q;
		$stmts = function_exists('mnbt_sql_statements') ? mnbt_sql_statements($sql) : explode(';', $sql);
		$ok = true;
		foreach ((array)$stmts as $st) {
			$st = trim((string)$st);
			if ($st === '') continue;
			if ($this->query($st) === false) {
				$ok = false;
				break;
			}
		}
		return $ok;
	}
	function escape($str){
		$str = (string)$str;
		if ($this->link instanceof PDO) {
			try {
				$quoted = $this->link->quote($str);
			} catch (Throwable $e) {
				$quoted = false;
			}
			if (is_string($quoted)) {
				if (strlen($quoted) >= 2 && $quoted[0] === "'" && substr($quoted, -1) === "'") {
					return substr($quoted, 1, -1);
				}
				return $quoted;
			}
		}
		return addslashes($str);
	}
	function insert($q, $data = null){
		if (is_array($data)) return $this->insert_array($q, $data);
		if ($this->query($q) === false) return false;
		if (!$this->link instanceof PDO) return false;
		try {
			return (int)$this->link->lastInsertId();
		} catch (Throwable $e) {
			$this->captureException($e);
			return false;
		}
	}
	function insert_id(){
		if (!$this->link instanceof PDO) return 0;
		try {
			return (int)$this->link->lastInsertId();
		} catch (Throwable $e) {
			return 0;
		}
	}
	function affected(){
		if ($this->result instanceof PDOStatement) {
			return (int)$this->result->rowCount();
		}
		return 0;
	}
	function insert_array($table, $array){
		if (!is_array($array) || $array === []) return false;
		$table = str_replace('`', '``', (string)$table);
		if ($table === '') return false;
		$cols = [];
		$holders = [];
		$params = [];
		foreach ($array as $col => $val) {
			$cols[] = '`' . str_replace('`', '``', (string)$col) . '`';
			$holders[] = '?';
			$params[] = $val;
		}
		$sql = 'INSERT INTO `' . $table . '` (' . implode(',', $cols) . ') VALUES (' . implode(',', $holders) . ')';
		$stmt = $this->prepare($sql, $params);
		if (!$stmt) return false;
		$this->result = $stmt;
		if (!$this->link instanceof PDO) return false;
		try {
			return (int)$this->link->lastInsertId();
		} catch (Throwable $e) {
			$this->captureException($e);
			return false;
		}
	}
	function prepare($sql, $params = []){
		$stmt = $this->prepareInternal($sql, $params);
		if (!$stmt) {
			$this->result = false;
			return false;
		}
		$this->result = $stmt;
		return $stmt;
	}
	function get_row_prepare($sql, $params = []){
		$stmt = $this->prepareInternal($sql, $params);
		if (!$stmt) return false;
		try {
			$row = $stmt->fetch(PDO::FETCH_ASSOC);
		} catch (Throwable $e) {
			$this->captureException($e);
			$row = false;
		}
		$stmt->closeCursor();
		return $row;
	}
	function get_all_prepare($sql, $params = []){
		$stmt = $this->prepareInternal($sql, $params);
		if (!$stmt) return false;
		try {
			$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
		} catch (Throwable $e) {
			$this->captureException($e);
			$rows = false;
		}
		$stmt->closeCursor();
		return is_array($rows) ? $rows : false;
	}
	function query_prepare($sql, $params = []){
		return $this->prepare($sql, $params) !== false;
	}
	function count_prepare($sql, $params = []){
		$stmt = $this->prepareInternal($sql, $params);
		if (!$stmt) return 0;
		try {
			$count = $stmt->fetchColumn();
		} catch (Throwable $e) {
			$this->captureException($e);
			$count = false;
		}
		$stmt->closeCursor();
		return (int)$count;
	}
	function error(){
		return '['.$this->errno.'] '.$this->error;
	}
	function close(){
		$this->result = null;
		$this->link = null;
		$this->clearError();
		return true;
	}
}
