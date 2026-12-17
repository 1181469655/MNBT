<?php

namespace MNBT\Modules\Domain\Provider;

/**
 * DNSPod（腾讯云 API 3.0）适配器（原 domain_shop 插件的 DomainShop_DNSPod）
 *
 * 文档：https://cloud.tencent.com/document/api/1427
 * - 接口域名：dnspod.tencentcloudapi.com，Version=2021-03-23
 * - 鉴权：腾讯云 API 密钥（SecretId + SecretKey），TC3-HMAC-SHA256 签名
 * - 请求：POST + application/json
 */
final class DnsPodProvider
{
	private string $apiId;
	private string $apiSecret;
	private string $endpoint = 'https://dnspod.tencentcloudapi.com';
	private string $service = 'dnspod';
	private string $version = '2021-03-23';
	private string $lastErr = '';

	public function __construct(string $apiId, string $apiSecret)
	{
		$this->apiId = $apiId;
		$this->apiSecret = $apiSecret;
	}

	public function lastError(): string
	{
		return $this->lastErr;
	}

	/**
	 * 取账号下的域名列表
	 *
	 * @return array<int, array{id:string,name:string}>
	 */
	public function listDomains(): array
	{
		$resp = $this->call('DescribeDomainList', ['Type' => 'ALL', 'Limit' => 1000]);
		if ($resp === false) {
			return [];
		}
		$out = [];
		foreach ((array)($resp['DomainList'] ?? []) as $d) {
			$out[] = ['id' => (string)($d['DomainId'] ?? ''), 'name' => (string)($d['Name'] ?? '')];
		}
		return $out;
	}

	/**
	 * 取某主域名下的解析记录（字段映射为小写风格，与旧适配器输出保持一致）
	 */
	public function listRecords(string $domain): array
	{
		$resp = $this->call('DescribeRecordList', [
			'Domain' => $domain,
			'Offset' => 0,
			'Limit' => 1000,
			'ErrorOnEmpty' => 'no',
		]);
		if ($resp === false) {
			return [];
		}
		$out = [];
		foreach ((array)($resp['RecordList'] ?? []) as $r) {
			$out[] = [
				'id' => (string)($r['RecordId'] ?? ''),
				'name' => (string)($r['Name'] ?? ''),
				'type' => (string)($r['Type'] ?? ''),
				'value' => (string)($r['Value'] ?? ''),
				'line' => (string)($r['Line'] ?? ''),
				'ttl' => (int)($r['TTL'] ?? 0),
				'mx' => (int)($r['MX'] ?? 0),
				'status' => (string)($r['Status'] ?? ''),
			];
		}
		return $out;
	}

	/**
	 * 创建记录
	 *
	 * @return string|false 远程记录 ID，失败返回 false
	 */
	public function createRecord(string $domain, string $name, string $type, string $value, int $ttl = 600, int $mx = 0)
	{
		$type = strtoupper($type);
		$params = [
			'Domain' => $domain,
			'SubDomain' => $name,
			'RecordType' => $type,
			'RecordLine' => '默认',
			'Value' => $value,
			'TTL' => $ttl,
		];
		if ($type === 'MX') {
			$params['MX'] = $mx;
		}
		$resp = $this->call('CreateRecord', $params);
		if ($resp === false) {
			return false;
		}
		return (string)($resp['RecordId'] ?? '');
	}

	/** 更新记录 */
	public function updateRecord(string $domain, string $recordId, string $name, string $type, string $value, int $ttl = 600, int $mx = 0): bool
	{
		$type = strtoupper($type);
		$params = [
			'Domain' => $domain,
			'RecordId' => (int)$recordId,
			'SubDomain' => $name,
			'RecordType' => $type,
			'RecordLine' => '默认',
			'Value' => $value,
			'TTL' => $ttl,
		];
		if ($type === 'MX') {
			$params['MX'] = $mx;
		}
		return $this->call('ModifyRecord', $params) !== false;
	}

	/** 删除记录 */
	public function deleteRecord(string $domain, string $recordId): bool
	{
		return $this->call('DeleteRecord', ['Domain' => $domain, 'RecordId' => (int)$recordId]) !== false;
	}

	/**
	 * 调用腾讯云 DNSPod API 3.0
	 *
	 * @return array|false 解析后的 Response 数组，失败返回 false（lastErr 记录原因）
	 */
	private function call(string $action, array $params)
	{
		$timestamp = time();
		$payload = json_encode($params, JSON_UNESCAPED_UNICODE);
		if ($payload === false) {
			$this->lastErr = '请求参数编码失败';
			return false;
		}
		$headers = [
			'Content-Type: application/json; charset=utf-8',
			'X-TC-Action: ' . $action,
			'X-TC-Timestamp: ' . $timestamp,
			'X-TC-Version: ' . $this->version,
			'Authorization: ' . $this->sign($action, $payload, $timestamp),
		];

		// 出站统一走内核的 HTTP 封装（含内网/协议安全策略）
		if (function_exists('mnbt_http_post')) {
			$res = mnbt_http_post($this->endpoint, $payload, ['timeout' => 15, 'headers' => $headers]);
			if (empty($res['ok'])) {
				$this->lastErr = (string)($res['error'] ?? '请求失败');
				return false;
			}
			return $this->parseResponse((string)($res['body'] ?? ''));
		}

		// 命令行/工具场景未加载插件引擎时回退原生 cURL
		if (!function_exists('curl_init')) {
			$this->lastErr = 'PHP 未启用 cURL 扩展';
			return false;
		}
		$ch = curl_init($this->endpoint);
		curl_setopt_array($ch, [
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $payload,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 15,
			CURLOPT_HTTPHEADER => $headers,
		]);
		$body = curl_exec($ch);
		$err = curl_error($ch);
		curl_close($ch);
		if ($body === false) {
			$this->lastErr = 'cURL 错误：' . $err;
			return false;
		}
		return $this->parseResponse((string)$body);
	}

	/**
	 * 解析 API 3.0 响应（统一包在 Response 中；存在 Error 视为失败）
	 *
	 * @return array|false
	 */
	private function parseResponse(string $body)
	{
		$arr = json_decode($body, true);
		if (!is_array($arr) || !isset($arr['Response']) || !is_array($arr['Response'])) {
			$this->lastErr = '响应解析失败：' . mb_substr($body, 0, 200);
			return false;
		}
		$resp = $arr['Response'];
		if (isset($resp['Error'])) {
			$this->lastErr = (string)(($resp['Error']['Message'] ?? '') ?: ($resp['Error']['Code'] ?? 'API 错误'));
			return false;
		}
		return $resp;
	}

	/** TC3-HMAC-SHA256 签名（腾讯云 API 3.0 签名方法 v3） */
	private function sign(string $action, string $payload, int $timestamp): string
	{
		$algorithm = 'TC3-HMAC-SHA256';
		$host = 'dnspod.tencentcloudapi.com';
		$date = gmdate('Y-m-d', $timestamp);

		$contentType = 'application/json; charset=utf-8';
		$canonicalHeaders = "content-type:$contentType\nhost:$host\nx-tc-action:" . strtolower($action) . "\n";
		$signedHeaders = 'content-type;host;x-tc-action';
		$hashedRequestPayload = hash('sha256', $payload);
		$canonicalRequest = "POST\n/\n\n$canonicalHeaders\n$signedHeaders\n$hashedRequestPayload";

		$credentialScope = "$date/{$this->service}/tc3_request";
		$hashedCanonicalRequest = hash('sha256', $canonicalRequest);
		$stringToSign = "$algorithm\n$timestamp\n$credentialScope\n$hashedCanonicalRequest";

		$secretDate = hash_hmac('sha256', $date, 'TC3' . $this->apiSecret, true);
		$secretService = hash_hmac('sha256', $this->service, $secretDate, true);
		$secretSigning = hash_hmac('sha256', 'tc3_request', $secretService, true);
		$signature = hash_hmac('sha256', $stringToSign, $secretSigning);

		return "$algorithm Credential={$this->apiId}/$credentialScope, SignedHeaders=$signedHeaders, Signature=$signature";
	}
}
