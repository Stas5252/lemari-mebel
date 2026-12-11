<?php
// Отправка заявок с сайта LeMARI на почту через mail() хостинга.
const LEAD_TO = 'mebel35@inbox.ru, stasbutov09@gmail.com';
const LEAD_FROM = 'noreply@xn--80ajkjgz.xn--p1ai';
const ALLOWED_ORIGINS = array('https://xn--80ajkjgz.xn--p1ai', 'https://www.xn--80ajkjgz.xn--p1ai', 'https://stas5252.github.io');
const FIELDS = array('Проект', 'Имя', 'Телефон', 'Telegram', 'Что нужно', 'Удобное время звонка', 'Комментарий', 'Согласие на обработку ПД', 'Страница');
const FORM_FIELDS = array('project' => 'Проект', 'name' => 'Имя', 'phone' => 'Телефон', 'telegram' => 'Telegram', 'type' => 'Что нужно', 'time' => 'Удобное время звонка', 'comment' => 'Комментарий');

$origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
if (in_array($origin, ALLOWED_ORIGINS, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: POST');
    header('Access-Control-Allow-Headers: Content-Type, Accept');
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

$isJson = isset($_SERVER['CONTENT_TYPE']) && stripos($_SERVER['CONTENT_TYPE'], 'application/json') !== false;

function finish($ok, $message, $isJson, $code = 0) {
    http_response_code($code ?: ($ok ? 200 : 400));
    if ($isJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('success' => $ok ? 'true' : 'false', 'message' => $message), JSON_UNESCAPED_UNICODE);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        $text = htmlspecialchars($message);
        echo "<!doctype html><meta charset=utf-8><meta name=viewport content='width=device-width,initial-scale=1'><title>LeMARI</title>"
           . "<body style='font:16px/1.5 sans-serif;background:#0d0e0f;color:#eee;display:grid;place-items:center;min-height:90vh;text-align:center'>"
           . "<div><p>$text</p><p><a style='color:#E08A3C' href='https://xn--80ajkjgz.xn--p1ai/'>Вернуться на сайт</a></p></div>";
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') finish(false, 'Метод не поддерживается.', $isJson);

if ($isJson) {
    $in = json_decode(file_get_contents('php://input', false, null, 0, 100000), true);
    if (!is_array($in)) finish(false, 'Некорректная заявка.', true);
    $honey = isset($in['_honey']) ? (string)$in['_honey'] : '';
    $subject = isset($in['_subject']) ? (string)$in['_subject'] : '';
    $data = array();
    foreach (FIELDS as $k) if (isset($in[$k]) && is_scalar($in[$k])) $data[$k] = (string)$in[$k];
} else {
    $honey = isset($_POST['_honey']) ? (string)$_POST['_honey'] : '';
    $subject = isset($_POST['_subject']) ? (string)$_POST['_subject'] : '';
    $data = array();
    foreach (FORM_FIELDS as $k => $label) if (isset($_POST[$k]) && is_scalar($_POST[$k])) $data[$label] = (string)$_POST[$k];
    if (!empty($_POST['consent'])) $data['Согласие на обработку ПД'] = 'да';
    $data['Страница'] = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '';
}

if ($honey !== '') finish(true, 'Заявка отправлена.', $isJson);

foreach ($data as $k => $v) $data[$k] = mb_substr(trim(str_replace("\0", '', $v)), 0, 10000);
if (empty($data['Имя']) || empty($data['Телефон']) || strlen(preg_replace('/\D/', '', $data['Телефон'])) < 10) {
    finish(false, 'Укажите имя и телефон.', $isJson);
}
if (!isset($data['Согласие на обработку ПД']) || $data['Согласие на обработку ПД'] !== 'да') finish(false, 'Нужно согласие на обработку персональных данных.', $isJson);

$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
$limitFile = sys_get_temp_dir() . '/lemari_' . md5($ip);
$lock = @fopen($limitFile, 'c+');
if ($lock) flock($lock, LOCK_EX);
$hits = array();
foreach (explode("\n", $lock ? stream_get_contents($lock) : '') as $t) if ((int)$t > time() - 600) $hits[] = (int)$t;
if (count($hits) >= 5) finish(false, 'Слишком много заявок. Позвоните нам: +7 981 434 08 88.', $isJson, 429);
$hits[] = time();
if ($lock) { ftruncate($lock, 0); rewind($lock); fwrite($lock, implode("\n", $hits)); fflush($lock); flock($lock, LOCK_UN); fclose($lock); }

$subject = trim(preg_replace('/[\r\n]+/', ' ', mb_substr($subject, 0, 150))) ?: 'Заявка с сайта LeMARI';
$data['Время'] = date('d.m.Y H:i');
$body = '';
foreach ($data as $k => $v) if ($v !== '') $body .= "$k: $v\n";

$headers = implode("\r\n", array(
    'From: =?UTF-8?B?' . base64_encode('Сайт LeMARI') . '?= <' . LEAD_FROM . '>',
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: base64',
));
$sent = mail(LEAD_TO, '=?UTF-8?B?' . base64_encode($subject) . '?=', chunk_split(base64_encode($body)), $headers, '-f' . LEAD_FROM);

if (!$sent) {
    finish(false, 'Не удалось отправить заявку. Позвоните нам: +7 981 434 08 88.', $isJson, 500);
}
finish(true, 'Заявка отправлена. Мы свяжемся с вами в ближайшее время.', $isJson);
