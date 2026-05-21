<?php
// index.php + backend.php combined
// Shows test form on GET request
// Handles PHPMailer form submission on POST request

ini_set('display_errors', 0);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Karachi');

// ---------- SHOW TEST FORM ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PHP Mail Test Form</title>

<style>
*{
    box-sizing:border-box;
}

body{
    margin:0;
    padding:40px 15px;
    font-family:Arial,Helvetica,sans-serif;
    background:#f4f4f4;
}

.container{
    max-width:500px;
    margin:auto;
    background:#fff;
    padding:25px;
    border-radius:12px;
    box-shadow:0 5px 20px rgba(0,0,0,.08);
}

h2{
    margin-top:0;
    text-align:center;
    color:#111;
}

input{
    width:100%;
    padding:14px;
    margin-bottom:15px;
    border:1px solid #dcdcdc;
    border-radius:8px;
    font-size:15px;
    outline:none;
}

input:focus{
    border-color:#1f6feb;
}

button{
    width:100%;
    border:none;
    padding:14px;
    border-radius:8px;
    background:#1f6feb;
    color:#fff;
    font-size:16px;
    cursor:pointer;
    transition:.2s;
}

button:hover{
    background:#1558c0;
}
</style>
</head>
<body>

<div class="container">

    <h2>PHP Mail Test Form</h2>

    <form method="POST" action="">

        <input
            type="text"
            name="first_name"
            placeholder="First Name"
            required
        >

        <input
            type="text"
            name="last_name"
            placeholder="Last Name"
            required
        >

        <input
            type="hidden"
            name="_subject"
            value="Test Form Submission"
        >

        <button type="submit">
            Submit
        </button>

    </form>

</div>

</body>
</html>
<?php
exit;
}

// ---------- API RESPONSE ----------
header('Content-Type: application/json; charset=UTF-8');

// ---------- LOAD PHPMAILER ----------
require __DIR__ . '/PHPMailer/src/Exception.php';
require __DIR__ . '/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// ---------- CORS ----------
function sendCORSHeaders(): void {

    header('Access-Control-Allow-Origin: *');

    header('Access-Control-Allow-Methods: POST, OPTIONS');

    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept, Origin');

    header('Access-Control-Expose-Headers: Content-Type, Location');

    header('Access-Control-Max-Age: 86400');

    header('Access-Control-Allow-Credentials: false');
}

sendCORSHeaders();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {

    http_response_code(200);

    echo json_encode([
        'success' => true,
        'message' => 'Preflight OK'
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    exit;
}

// ---------- HELPERS ----------
function jsonResponse(int $code, array $data): void {

    http_response_code($code);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

function safeSubstr(string $value, int $start, int $length): string {

    if (function_exists('mb_substr')) {
        return mb_substr($value, $start, $length);
    }

    return substr($value, $start, $length);
}

function getClientIP(): string {

    $keys = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_REAL_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_CLIENT_IP',
        'REMOTE_ADDR'
    ];

    foreach ($keys as $key) {

        if (!empty($_SERVER[$key])) {

            $raw = explode(',', (string)$_SERVER[$key]);

            foreach ($raw as $ip) {

                $ip = trim($ip);

                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
    }

    return '0.0.0.0';
}

function isPublicIP(string $ip): bool {

    return (bool) filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    );
}

function fetchUrl(string $url, int $timeout = 6): string|false {

    if (function_exists('curl_init')) {

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Mozilla/5.0 PHP Form Handler'
        ]);

        $res = curl_exec($ch);

        curl_close($ch);

        return $res;
    }

    return false;
}

function getCountryByIP(string $ip): string {

    if (!$ip || $ip === '0.0.0.0') {
        return 'Unknown Country';
    }

    if (!isPublicIP($ip)) {
        return 'Local/Private IP';
    }

    $json = fetchUrl(
        "https://api.country.is/" . rawurlencode($ip)
    );

    if ($json) {

        $data = json_decode($json, true);

        if (!empty($data['country'])) {
            return (string) $data['country'];
        }
    }

    return 'Unknown Country';
}

function getDeviceType(string $ua): string {

    $ua = strtolower($ua);

    if (preg_match('/tablet|ipad/', $ua)) {
        return 'Tablet';
    }

    if (preg_match('/mobile|android|iphone|ipod/', $ua)) {
        return 'Mobile';
    }

    if (strpos($ua, 'windows') !== false) {
        return 'Windows PC';
    }

    if (
        strpos($ua, 'macintosh') !== false ||
        strpos($ua, 'mac os') !== false
    ) {
        return 'Mac';
    }

    if (strpos($ua, 'linux') !== false) {
        return 'Linux PC';
    }

    return 'Unknown Device';
}

function textSafe($s, int $len = 5000): string {

    if (is_array($s) || is_object($s)) {

        $s = json_encode(
            $s,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    $s = trim((string)$s);

    $s = preg_replace("/[\r\n\t]+/", " ", $s);

    $s = strip_tags($s);

    return safeSubstr($s, 0, $len);
}

function keySafe($k): string {

    $k = trim((string)$k);

    $k = preg_replace(
        '/[^a-zA-Z0-9_\- .\[\]]+/',
        '',
        $k
    );

    $k = preg_replace('/\s+/', ' ', $k);

    return safeSubstr($k, 0, 120);
}

// ---------- REQUEST META ----------
$ip        = getClientIP();

$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

$country   = getCountryByIP($ip);

$device    = getDeviceType($userAgent);

$timestamp = date('Y-m-d H:i:s');

// ---------- FORM DATA ----------
$postData = [];

foreach ($_POST as $k => $v) {

    $cleanKey = keySafe($k);

    $postData[$cleanKey] = textSafe($v);
}

if (empty($postData)) {

    jsonResponse(400, [
        'success' => false,
        'error'   => 'Missing form data'
    ]);
}

// ---------- EMAIL TABLE ----------
$tableRows = '';

foreach ($postData as $k => $v) {

    $tableRows .= '
    <tr>
        <td style="
            padding:10px;
            border:1px solid #eee;
            font-weight:bold;
            background:#fafafa;
            width:35%;
        ">
            ' . htmlspecialchars($k) . '
        </td>

        <td style="
            padding:10px;
            border:1px solid #eee;
        ">
            ' . htmlspecialchars($v) . '
        </td>
    </tr>';
}

// ---------- PLAIN TEXT ----------
$plainMessage  = "=== New Form Submission ===\n\n";

foreach ($postData as $k => $v) {

    $plainMessage .= "{$k}: {$v}\n";
}

$plainMessage .= "\n--------------------------\n";

$plainMessage .= "IP: {$ip}\n";

$plainMessage .= "Country: {$country}\n";

$plainMessage .= "Device: {$device}\n";

$plainMessage .= "Timestamp: {$timestamp}\n";

$plainMessage .= "User Agent: {$userAgent}\n";

// ---------- EMAIL BODY ----------
$htmlBody = '
<html>
<body style="
    margin:0;
    padding:20px;
    background:#f4f4f4;
    font-family:Arial,Helvetica,sans-serif;
">

<div style="
    max-width:700px;
    margin:auto;
    background:#ffffff;
    border-radius:10px;
    overflow:hidden;
    box-shadow:0 2px 10px rgba(0,0,0,.08);
">

<div style="
    background:#1f6feb;
    padding:20px;
    color:#fff;
">
    <h2 style="margin:0;">
        New Form Submission
    </h2>
</div>

<div style="padding:20px;">

<table
    width="100%"
    cellpadding="0"
    cellspacing="0"
    style="border-collapse:collapse;"
>
' . $tableRows . '
</table>

<br><br>

<h3 style="margin-top:0;">
    Technical Details
</h3>

<table
    width="100%"
    cellpadding="0"
    cellspacing="0"
    style="border-collapse:collapse;"
>

<tr>
<td style="padding:10px;border:1px solid #eee;font-weight:bold;">
IP
</td>
<td style="padding:10px;border:1px solid #eee;">
' . htmlspecialchars($ip) . '
</td>
</tr>

<tr>
<td style="padding:10px;border:1px solid #eee;font-weight:bold;">
Country
</td>
<td style="padding:10px;border:1px solid #eee;">
' . htmlspecialchars($country) . '
</td>
</tr>

<tr>
<td style="padding:10px;border:1px solid #eee;font-weight:bold;">
Device
</td>
<td style="padding:10px;border:1px solid #eee;">
' . htmlspecialchars($device) . '
</td>
</tr>

<tr>
<td style="padding:10px;border:1px solid #eee;font-weight:bold;">
Timestamp
</td>
<td style="padding:10px;border:1px solid #eee;">
' . htmlspecialchars($timestamp) . '
</td>
</tr>

<tr>
<td style="padding:10px;border:1px solid #eee;font-weight:bold;">
User Agent
</td>
<td style="padding:10px;border:1px solid #eee;">
' . htmlspecialchars($userAgent) . '
</td>
</tr>

</table>

</div>

</div>

</body>
</html>';

// ---------- SMTP ----------
$smtpHost = 'smtp.gmail.com';

$smtpPort = 465;

$smtpUser = 'help.donate.with.us@gmail.com';

$smtpPass = 'twwl sfel aewk jtlq';

$mail = new PHPMailer(true);

try {

    $mail->isSMTP();

    $mail->Host = $smtpHost;

    $mail->SMTPAuth = true;

    $mail->Username = $smtpUser;

    $mail->Password = $smtpPass;

    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;

    $mail->Port = $smtpPort;

    $mail->CharSet = 'UTF-8';

    $mail->setFrom(
        $smtpUser,
        'Complete Process'
    );

    $mail->addAddress('cookiya8@gmail.com');

    $mail->Subject = 'New Form Submission';

    $mail->isHTML(true);

    $mail->Body = $htmlBody;

    $mail->AltBody = $plainMessage;

    $mail->send();

    jsonResponse(200, [
        'success' => true,
        'message' => 'Email sent successfully'
    ]);

} catch (Exception $e) {

    jsonResponse(500, [
        'success' => false,
        'error' => 'Failed to send email',
        'detail' => $mail->ErrorInfo
    ]);
}
?>
