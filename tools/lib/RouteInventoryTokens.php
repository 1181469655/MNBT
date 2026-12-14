<?php
/**
 * 路由清单 token 辅助函数（R17/P2-0）
 *
 * 由 tools/route-inventory.php 引入；提供 token 过滤、原始参数文本与标量字面量解析。
 */

declare(strict_types=1);

/** @param array<int, array{id:?int,text:string,line:int}> $tokens */
function mnbt_contract_is_ignored_token(array $tok): bool
{
	return $tok['id'] === T_WHITESPACE || $tok['id'] === T_COMMENT || $tok['id'] === T_DOC_COMMENT;
}

/**
 * 原始参数文本：拼接 token 文本（含空白/注释）后折叠空白，确保跨行调用与源码一致。
 *
 * @param array<int, array{id:?int,text:string,line:int}> $toks
 */
function mnbt_contract_arg_raw(array $toks): string
{
	$text = '';
	foreach ($toks as $tok) {
		$text .= $tok['text'];
	}
	$text = trim($text);
	$collapsed = preg_replace('/\s+/', ' ', $text);
	return is_string($collapsed) ? $collapsed : $text;
}

/**
 * 参数是否为闭包/箭头函数（闭包体不写入基线，避免体积膨胀）。
 *
 * @param array<int, array{id:?int,text:string,line:int}> $toks
 */
function mnbt_contract_arg_is_closure(array $toks): bool
{
	$sig = [];
	foreach ($toks as $tok) {
		if (mnbt_contract_is_ignored_token($tok)) {
			continue;
		}
		$sig[] = $tok;
		if (count($sig) >= 3) {
			break;
		}
	}
	if ($sig === []) {
		return false;
	}
	$firstId = $sig[0]['id'];
	if ($firstId === T_FUNCTION) {
		return true;
	}
	if (defined('T_FN') && $firstId === T_FN) {
		return true;
	}
	if ($firstId === T_STATIC && isset($sig[1])) {
		if ($sig[1]['id'] === T_FUNCTION) {
			return true;
		}
		if (defined('T_FN') && $sig[1]['id'] === T_FN) {
			return true;
		}
	}
	return false;
}

/** 单引号字符串解码（PHP 单引号只识别 \\ 与 \' 两种转义） */
function mnbt_contract_decode_single_quoted(string $inner): string
{
	$out = '';
	$len = strlen($inner);
	for ($i = 0; $i < $len; $i++) {
		$ch = $inner[$i];
		if ($ch === '\\' && $i + 1 < $len && ($inner[$i + 1] === '\\' || $inner[$i + 1] === "'")) {
			$out .= $inner[$i + 1];
			$i++;
			continue;
		}
		$out .= $ch;
	}
	return $out;
}

/**
 * 解析参数中的标量字面量。
 *
 * @param array<int, array{id:?int,text:string,line:int}> $toks
 * @return array{kind:string,value:mixed} kind = literal | expr
 */
function mnbt_contract_arg_scalar(array $toks): array
{
	$sig = [];
	foreach ($toks as $tok) {
		if (mnbt_contract_is_ignored_token($tok)) {
			continue;
		}
		$sig[] = $tok;
	}
	if (count($sig) === 1) {
		$tok = $sig[0];
		if ($tok['id'] === T_CONSTANT_ENCAPSED_STRING) {
			$text = $tok['text'];
			$quote = $text[0] ?? '';
			$inner = substr($text, 1, -1);
			if ($quote === "'") {
				return ['kind' => 'literal', 'value' => mnbt_contract_decode_single_quoted($inner)];
			}
			return ['kind' => 'literal', 'value' => stripcslashes($inner)];
		}
		if ($tok['id'] === T_LNUMBER) {
			return ['kind' => 'literal', 'value' => (int)$tok['text']];
		}
		if ($tok['id'] === T_STRING) {
			$lower = strtolower($tok['text']);
			if ($lower === 'null') {
				return ['kind' => 'literal', 'value' => null];
			}
			if ($lower === 'true') {
				return ['kind' => 'literal', 'value' => true];
			}
			if ($lower === 'false') {
				return ['kind' => 'literal', 'value' => false];
			}
		}
	}
	return ['kind' => 'expr', 'value' => mnbt_contract_arg_raw($toks)];
}

/**
 * 提取回调参数表示：闭包标注为 closure，字符串字面量取函数/方法名，其它保留表达式原文。
 *
 * @param array<int, array{id:?int,text:string,line:int}>|null $toks
 */
function mnbt_contract_callback_repr(?array $toks): ?string
{
	if ($toks === null) {
		return null;
	}
	if (mnbt_contract_arg_is_closure($toks)) {
		return 'closure';
	}
	$parsed = mnbt_contract_arg_scalar($toks);
	if ($parsed['kind'] === 'literal' && is_string($parsed['value'])) {
		return $parsed['value'];
	}
	return (string)$parsed['value'];
}
