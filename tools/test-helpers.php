<?php
// Pembantu ujian HTTP untuk tools/verify-bN.php (CLI sahaja): check(), kelas Browser (cookie, CSRF),
// log masuk owner/vendor/ibu bapa, buang kunci ujian. Dimuat selepas core/bootstrap.php.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

$passed = 0;
$failed = 0;

function check($label, $condition)
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [LULUS] $label\n";
    } else {
        $failed++;
        echo "  [GAGAL] $label\n";
    }
}

// Pelanggan HTTP dengan balang cookie sendiri (satu pelayar)
class Browser
{
    public $csrf = '';
    public $bearer = '';   // B15: token apps → header Authorization: Bearer
    private $jar;
    private $base;

    public function __construct($base)
    {
        $this->base = $base;
        $this->jar = tempnam(sys_get_temp_dir(), 'kopjar');
    }

    // Buka halaman: [status, lokasi redirect, html]. Token CSRF dibaca dari <body data-csrf>
    public function page($path)
    {
        $result = $this->send('GET', $path, null);
        if (preg_match('/data-csrf="([a-f0-9]*)"/', $result['body'], $m) && $m[1] !== '') {
            $this->csrf = $m[1];
        }
        return $result;
    }

    public function get($route, $params = [])
    {
        $query = $params ? '?' . http_build_query($params) : '';
        return $this->send('GET', 'api/v1/' . $route . '.php' . $query, null)['json'];
    }

    public function getStatus($route)
    {
        return $this->send('GET', 'api/v1/' . $route . '.php', null)['status'];
    }

    // Status HTTP GET dengan parameter (B6): status('store/kit', ['slug' => 'x'])
    public function status($route, $params = [])
    {
        $query = $params ? '?' . http_build_query($params) : '';
        return $this->send('GET', 'api/v1/' . $route . '.php' . $query, null)['status'];
    }

    public function post($route, $body = [], $withCsrf = true)
    {
        return $this->send('POST', 'api/v1/' . $route . '.php', $body, $withCsrf)['json'];
    }

    public function postStatus($route, $body = [], $withCsrf = true)
    {
        return $this->send('POST', 'api/v1/' . $route . '.php', $body, $withCsrf)['status'];
    }

    public function cookie($name)
    {
        foreach (file($this->jar) as $line) {
            $parts = explode("\t", trim($line));
            if (count($parts) === 7 && $parts[5] === $name) {
                return $parts[6];
            }
        }
        return null;
    }

    // Pengendali curl untuk POST API (B7: permintaan serentak melalui parallelPost)
    public function postHandle($route, $body = [])
    {
        return $this->handle('POST', 'api/v1/' . $route . '.php', $body, true);
    }

    // Permintaan penuh (B14): [status, location, body, json, headers: [ 'nama-huruf-kecil' => [nilai, …] ]]
    // $route = laluan API ('vendor/products/list') ATAU halaman ('vendor/index.php' — ada .php)
    public function raw($method, $route, $params = [], $withCsrf = true)
    {
        $path = substr($route, -4) === '.php' ? $route : 'api/v1/' . $route . '.php';
        if ($method === 'GET' && $params) {
            $path .= (strpos($path, '?') === false ? '?' : '&') . http_build_query($params);
        }
        return $this->send($method, $path, $method === 'GET' ? null : $params, $withCsrf);
    }

    private function send($method, $path, $body, $withCsrf = true)
    {
        $curl = $this->handle($method, $path, $body, $withCsrf);
        $headers = [];
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, function ($handle, $line) use (&$headers) {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $headers[strtolower(trim($parts[0]))][] = trim($parts[1]);
            }
            return strlen($line);
        });
        $raw = (string) curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $location = (string) curl_getinfo($curl, CURLINFO_REDIRECT_URL);
        curl_close($curl);
        return ['status' => $status, 'location' => $location, 'body' => $raw, 'json' => json_decode($raw, true), 'headers' => $headers];
    }

    private function handle($method, $path, $body, $withCsrf)
    {
        $curl = curl_init($this->base . '/' . $path);
        $headers = ['Accept: application/json'];
        if ($this->bearer !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->bearer;
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR      => $this->jar,
            CURLOPT_COOKIEFILE     => $this->jar,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 20,
        ]);
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/json';
            if ($withCsrf) {
                $headers[] = 'X-CSRF-Token: ' . $this->csrf;
            }
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
        }
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        return $curl;
    }
}

// Hantar beberapa POST serentak (curl_multi) — pelayan mesti dimulakan dengan PHP_CLI_SERVER_WORKERS > 1.
// $requests = [[Browser, laluan, badan], ...] → senarai jawapan JSON ikut tertib yang sama
function parallelPost(array $requests)
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as $request) {
        $handle = $request[0]->postHandle($request[1], $request[2]);
        curl_multi_add_handle($multi, $handle);
        $handles[] = $handle;
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.05);
    } while ($running > 0);
    $results = [];
    foreach ($handles as $handle) {
        $results[] = json_decode((string) curl_multi_getcontent($handle), true);
        curl_multi_remove_handle($multi, $handle);
        curl_close($handle);
    }
    curl_multi_close($multi);
    return $results;
}

// Semakan "awalan laluan dalam Api.livePrefixes" (B9–B13). Sejak B14 api.js tiada mock langsung — semua laluan sebenar
function apiRouteLive($apiJs, $needle)
{
    return strpos($apiJs, $needle) !== false || strpos($apiJs, 'Mock.') === false;
}

function totpNow($secret, $offset = 0)
{
    return Totp::codeAt($secret, Totp::currentStep() + $offset);
}

// Log masuk owner penuh (2FA). Pulangkan [Browser, rahsia TOTP]
function ownerLogin($base, $email, $secret = null)
{
    $browser = new Browser($base);
    $browser->page('owner/login.php');
    $res = $browser->post('owner/auth/login', ['email' => $email, 'password' => 'Demo@12345']);
    if (!empty($res['data']['setup'])) {
        $secret = $res['data']['setup']['secret'];
        $browser->post('owner/auth/verify-2fa', ['code' => totpNow($secret)]);
    } else {
        // 2FA sudah disediakan di luar skrip (cth. log masuk manual) → baca rahsia tersimpan (disulitkan), seperti tools/dev-totp.php
        if ($secret === null) {
            $encrypted = Database::fetchValue("SELECT totp_secret FROM platform_users WHERE email = ?", [strtolower($email)]);
            $secret = $encrypted === null ? null : Crypto::decrypt($encrypted);
        }
        $browser->post('owner/auth/verify-2fa', ['code' => totpNow($secret, 1)]);
    }
    return [$browser, $secret];
}

function vendorLogin($base, $email)
{
    $browser = new Browser($base);
    $browser->page('vendor/login.php');
    $browser->post('vendor/auth/login', ['email' => $email, 'password' => 'Demo@12345']);
    $browser->page('vendor/login.php');
    return $browser;
}

function storeLogin($base, $login, $password = 'Demo@12345')
{
    $browser = new Browser($base);
    $browser->page('store/index.php?page=login');
    $res = $browser->post('store/auth/login', ['login' => $login, 'password' => $password]);
    $browser->page('store/index.php');
    return [$browser, $res];
}

// Seed menetapkan tempoh langganan pada tarikh tetap (V01 tahunan 2026-01-05 → 2027-01-04, V02 bulanan 2026-10-11 → 2026-11-10),
// sesuai untuk ujian sekitar Nov 2026. Supaya ujian lulus pada mana-mana tarikh, tempoh dialih relatif kepada hari ini dengan
// bentuk yang sama: V01 tahunan jauh dari tamat (> 30 hari, tiada draf pembaharuan), V02 bulanan "hampir tamat" (≤ 30 hari, > 7 hari).
// Modul aktif yang tamat bersama tempoh lama dialih ke tarikh akhir baharu. Panggil SELEPAS snapshot jadual (dipulihkan di hujung).
// Pulangkan [vendor_id => [start, end]].
function alignSeedPeriods()
{
    $today = date('Y-m-d');
    $plan = [1 => [-100, 'yearly'], 2 => [-20, 'monthly']];
    $result = [];
    foreach ($plan as $vendorId => $shape) {
        $sub = Database::fetchOne("SELECT id, billing_cycle, current_period_end FROM subscriptions WHERE vendor_id = ? ORDER BY id DESC LIMIT 1",
            [$vendorId]);
        if ($sub === null || $sub['billing_cycle'] !== $shape[1]) {
            continue;
        }
        $start = BillingPeriod::addDays($today, $shape[0]);
        $end = BillingPeriod::endFor($start, $shape[1]);
        Database::execute("UPDATE cooperative_modules SET ends_at = ? WHERE vendor_id = ? AND ends_at = ?",
            [$end, $vendorId, $sub['current_period_end']]);
        Database::execute("UPDATE subscriptions SET current_period_start = ?, current_period_end = ? WHERE id = ?",
            [$start, $end, (int) $sub['id']]);
        $result[$vendorId] = [$start, $end];
    }
    return $result;
}

// Jualan murah seed (id 1, SMK Seri Indah) sentiasa sedang berjalan: mula 30 hari lalu, tamat 10 hari lagi.
// Panggil SELEPAS snapshot jadual clearance_sales (dipulihkan di hujung).
function alignSeedClearanceSale()
{
    Database::execute("UPDATE clearance_sales SET starts_at = ?, ends_at = ? WHERE id = 1",
        [BillingPeriod::addDays(date('Y-m-d'), -30) . ' 00:00:00', BillingPeriod::addDays(date('Y-m-d'), 10) . ' 23:59:59']);
}

function clearTestLocks()
{
    Database::execute("DELETE FROM login_attempts WHERE ip_address IN ('127.0.0.1', '::1', '0.0.0.0')");
    Database::execute("DELETE FROM rate_limits WHERE bucket_key LIKE '%127.0.0.1%' OR bucket_key LIKE 'forgot:%' OR bucket_key LIKE 'resend_verify:%'"
        . " OR bucket_key LIKE 'store_cart:%' OR bucket_key LIKE 'store_child_save:%' OR bucket_key LIKE 'store_checkout:%'"
        . " OR bucket_key LIKE 'store_payment_%' OR bucket_key LIKE 'vendor_gateway_test:%'"
        . " OR bucket_key LIKE 'pickup_code:%' OR bucket_key LIKE 'pickup_search:%'"
        . " OR bucket_key LIKE 'api_token:%' OR bucket_key LIKE 'store_push_register:%'");
}
