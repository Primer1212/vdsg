<?php
/**
 * Обработчик формы заявки. Работает на обычном шаред-хостинге через mail().
 * БД не используется (одностраничник без админки). Резервная копия — в
 * leads.csv (создаётся рядом автоматически). Письмо уходит на e-mail из config.php.
 */
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Метод не разрешён']); exit;
}

$cfg = require __DIR__ . '/config.php';
$to  = $cfg['contacts']['email'];

function clean($v){ return trim(strip_tags((string)($v ?? ''))); }
function slen($s){ return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s); }

$name    = clean($_POST['name']    ?? '');
$phone   = clean($_POST['phone']   ?? '');
$message = clean($_POST['message'] ?? '');
$consent = isset($_POST['consent']);
$trap    = clean($_POST['website'] ?? ''); // honeypot (скрытое поле для ботов)

if ($trap !== '') { echo json_encode(['ok' => true]); exit; } // тихо игнорируем бота

if ($name === '' || $phone === '') {
    echo json_encode(['ok' => false, 'error' => 'Заполните имя и телефон']); exit;
}
if (!$consent) {
    echo json_encode(['ok' => false, 'error' => 'Нужно согласие на обработку ПД']); exit;
}
if (slen($name) > 80 || slen($phone) > 30 || slen($message) > 1500) {
    echo json_encode(['ok' => false, 'error' => 'Слишком длинные данные']); exit;
}

$ip   = $_SERVER['REMOTE_ADDR'] ?? '';
$date = date('d.m.Y H:i');

/* --- Резервная запись в CSV (на случай, если письмо не дошло) --- */
$csv = __DIR__ . '/leads.csv';
@file_put_contents(
    $csv,
    sprintf("%s;%s;%s;%s;%s\n", $date,
        str_replace(';', ',', $name),
        str_replace(';', ',', $phone),
        str_replace([';', "\n"], [',', ' '], $message),
        $ip),
    FILE_APPEND | LOCK_EX
);

/* --- Письмо --- */
$subject = '=?UTF-8?B?' . base64_encode('Заявка с сайта AlipovART') . '?=';
$body  = "Новая заявка с сайта AlipovART\n\n";
$body .= "Имя: $name\n";
$body .= "Телефон: $phone\n";
$body .= "Сообщение: " . ($message !== '' ? $message : '—') . "\n";
$body .= "Дата: $date\nIP: $ip\n";

$fromDomain = $_SERVER['SERVER_NAME'] ?? 'localhost';
$headers  = "From: AlipovART <noreply@{$fromDomain}>\r\n";
$headers .= "Reply-To: $to\r\n";
$headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
$headers .= "MIME-Version: 1.0\r\n";

$sent = @mail($to, $subject, $body, $headers);

// Даже если mail() недоступен на хостинге — заявка уже в leads.csv
echo json_encode(['ok' => true, 'mail' => (bool)$sent]);
