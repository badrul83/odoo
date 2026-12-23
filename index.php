<?php
declare(strict_types=1);

// Open the shared hosted ERP when its HTTPS certificate can be verified.
// Keep the browser-only workspace available while hosting is being configured.
$host = 'sf.hbhventurellc.com';
$context = stream_context_create(['ssl' => [
    'verify_peer' => true,
    'verify_peer_name' => true,
    'peer_name' => $host,
    'SNI_enabled' => true,
]]);
$connection = @stream_socket_client('tls://' . $host . ':443', $errorNumber, $errorMessage, 3, STREAM_CLIENT_CONNECT, $context);
header('Cache-Control: no-store');
if ($connection !== false) {
    fclose($connection);
    header('Location: https://' . $host . '/#launcher', true, 302);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
$html = file_get_contents(__DIR__ . '/legacy-workspace.html');
$notice = '<aside style="position:fixed;bottom:12px;left:12px;z-index:99999;background:#fff4db;color:#533900;padding:12px 16px;border:1px solid #d9a64b;border-radius:8px;font:14px system-ui">লাইভ ERP-এর নিরাপদ সংযোগ পাওয়া যাচ্ছে না। এই লোকাল পেজের ডেটা আলাদা থাকবে। HTTPS ঠিক হলে আবার খুলুন।</aside>';
echo str_replace('</body>', $notice . '</body>', $html === false ? '' : $html);

