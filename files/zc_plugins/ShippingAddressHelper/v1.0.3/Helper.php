<?php
defined('IS_ADMIN_FLAG') || exit;

final class PwSah
{
    const DEFAULTS = [
        'enabled'=>0, 'key'=>'', 'countries'=>'US', 'override'=>1, 'units'=>1, 'cass'=>0,
        'zip4'=>1, 'po'=>0, 'timeout'=>4, 'limit'=>4500, 'debug'=>0, 'open'=>1,
        'account_autocomplete'=>0, 'account_validation'=>0,
        'autocomplete'=>0, 'minimum'=>4, 'places_limit'=>3000, 'opc'=>1,
    ];
    public array $cfg;
    public string $error = '';
    private string $table = DB_PREFIX . 'pw_sah';

    public static function text(string $key): string
    {
        static $labels;
        if ($labels === null) {
            $labels = require __DIR__ . '/languages/english.php';
            $lang = $_SESSION['language'] ?? 'english';
            if (is_string($lang) && $lang !== 'english' && preg_match('/^[a-zA-Z0-9_-]+$/D', $lang)) {
                $file = __DIR__ . '/languages/' . $lang . '.php';
                if (is_file($file)) {
                    $labels = (require $file) + $labels;
                }
            }
        }
        return htmlspecialchars($labels[$key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function __construct()
    {
        $this->cfg = (json_decode($this->read('settings'), true) ?: []) + self::DEFAULTS;
    }

    public function read(string $id): string
    {
        global $db;
        return $db->Execute("SELECT payload FROM $this->table WHERE item='" . zen_db_input($id) . "'")->fields['payload'] ?? '';
    }

    public function save(string $id, string $value): void
    {
        global $db;
        $db->Execute("INSERT INTO $this->table (item,payload) VALUES ('" . zen_db_input($id) . "','" .
            zen_db_input($value) . "') ON DUPLICATE KEY UPDATE payload=VALUES(payload)");
    }

    public function count(string $type): int
    {
        global $db;
        $id = zen_db_input($type . date('Ym'));
        return (int)($db->Execute("SELECT hits FROM $this->table WHERE item='$id'")->fields['hits'] ?? 0);
    }

    private function reserve(string $type): bool
    {
        global $db;
        $id = ($type === 'check' ? 'check' : 'places') . date('Ym');
        $cap = (int)$this->cfg[$type === 'check' ? 'limit' : 'places_limit'];
        $db->Execute("INSERT IGNORE INTO $this->table (item,payload) VALUES ('$id','')");
        $db->Execute("UPDATE $this->table SET hits=hits+1 WHERE item='$id' AND hits<$cap");
        return $db->affectedRows() === 1;
    }

    public function request(string $type, array $input): array
    {
        $this->error = '';
        if (!$this->cfg['key'] || !function_exists('curl_init')) {
            $this->error = !$this->cfg['key'] ? 'Save the server API key before testing.' : 'PHP cURL is unavailable.';
            return [];
        }
        if (!$this->reserve($type)) {
            $this->error = 'Monthly request limit reached';
            return [];
        }
        $url = $type === 'check' ? 'https://addressvalidation.googleapis.com/v1:validateAddress'
            : 'https://places.googleapis.com/v1/places:autocomplete';
        $headers = ['Content-Type: application/json', 'X-Goog-Api-Key: ' . $this->cfg['key']];
        if ($type === 'details') {
            $url = 'https://places.googleapis.com/v1/places/' . rawurlencode($input['id']);
            $headers[] = 'X-Goog-FieldMask: postalAddress';
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT=>2, CURLOPT_TIMEOUT=>(int)$this->cfg['timeout'],
        ]);
        if ($type !== 'details') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($input));
        }
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $data = json_decode((string)$body, true);
        if ($this->cfg['debug']) {
            error_log("Shipping Address Helper $type HTTP $code curl " . curl_errno($ch));
        }
        if ($code !== 200 || !is_array($data) || ($type === 'check' && empty($data['result']['verdict']))) {
            $this->error = 'Google HTTP ' . $code . ', cURL ' . curl_errno($ch);
            if (IS_ADMIN_FLAG && $type === 'check' && is_array($data['error'] ?? null)) {
                $this->error .= $this->testError($data['error']);
            }
            return [];
        }
        return $data;
    }

    // Only the admin connection test receives provider details. Never log the body.
    private function testError(array $error): string
    {
        $parts = [];
        $status = $error['status'] ?? '';
        if (is_string($status) && preg_match('/^[A-Z][A-Z0-9_]{1,80}$/D', $status)) {
            $parts[] = $status;
        }
        foreach (is_array($error['details'] ?? null) ? $error['details'] : [] as $detail) {
            if (!is_array($detail)) {
                continue;
            }
            $reason = $detail['reason'] ?? '';
            if (is_string($reason) && preg_match('/^[A-Z][A-Z0-9_]{1,100}$/D', $reason)) {
                $parts[] = $reason;
            }
            foreach (['callerIp', 'clientIp', 'ipAddress', 'ip'] as $field) {
                $ip = $detail['metadata'][$field] ?? '';
                if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
                    $parts[] = 'IP seen by Google: ' . $ip;
                    break;
                }
            }
        }
        if (is_string($error['message'] ?? null)) {
            $parts[] = trim(preg_replace('/\s+/', ' ', $error['message']));
        }
        $text = implode(' | ', array_unique(array_filter($parts)));
        $key = (string)$this->cfg['key'];
        if ($key !== '') {
            $text = str_replace($key, '[redacted]', $text);
        }
        $text = preg_replace('/AIza[A-Za-z0-9_-]+|(?:key|token|authorization)\s*[:=]\s*\S+/i', '[redacted]', $text);
        return $text === '' ? '' : ' - ' . substr($text, 0, 800);
    }

    public function check(array $p): array
    {
        $body = ['address'=>$p];
        if ($this->cfg['cass'] && in_array($p['regionCode'], ['US','PR'], true)) {
            $body['enableUspsCass'] = true;
        }
        return $this->request('check', $body)['result'] ?? [];
    }

    public static function postal(array $d): array
    {
        return [
            'regionCode'=>strtoupper($d['country']['iso_code_2'] ?? ''),
            'addressLines'=>array_values(array_filter([trim($d['street_address'] ?? ''), trim($d['suburb'] ?? '')], 'strlen')),
            'locality'=>trim($d['city'] ?? ''), 'administrativeArea'=>trim(($d['state_code'] ?? '') ?: ($d['state'] ?? '')),
            'postalCode'=>trim($d['postcode'] ?? ''),
        ];
    }

    public static function decide(array $r, bool $units): string
    {
        $v = $r['verdict'] ?? [];
        $action = $v['possibleNextAction'] ?? '';
        $missing = $r['address']['missingComponentTypes'] ?? [];
        if ($action === 'FIX' || array_diff($missing, ['subpremise'])) {
            return 'fix';
        }
        if ($action === 'CONFIRM_ADD_SUBPREMISES' || in_array('subpremise', $missing, true)
            || ($r['uspsData']['dpvConfirmation'] ?? '') === 'D') {
            return $units ? 'unit' : 'confirm';
        }
        if ($action === 'ACCEPT') {
            return 'accept';
        }
        if ($action === 'CONFIRM') {
            return 'confirm';
        }
        if (empty($v['addressComplete']) || !in_array($v['validationGranularity'] ?? '', ['PREMISE','SUB_PREMISE'], true)) {
            return 'fix';
        }
        return !empty($v['hasUnconfirmedComponents']) || !empty($v['hasReplacedComponents'])
            || !empty($v['hasInferredComponents']) ? 'confirm' : 'accept';
    }

    public static function box(array $p): bool
    {
        return (bool)preg_match('/\b(?:p[ .]*o[ .]*|post office +)box\b/i', implode(' ', $p['addressLines'] ?? []));
    }
}
