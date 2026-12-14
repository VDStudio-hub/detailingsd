<?php
session_start();

$allowedOrigins = [
    'https://detailingsd-mozyr.by',
    'https://www.detailingsd-mozyr.by',
    'http://localhost'
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: " . $origin);
}
header("Content-Type: application/json; charset=UTF-8");
header("X-Content-Type-Options: nosniff");

$botToken = "9291467911:AAFzvQfwyhCpNgj6uciRrPoUjP3ZxRuXX48";
$chatId   = "1132750540";

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$limitFile = sys_get_temp_dir() . '/af_rate_' . md5($ip);
if (file_exists($limitFile) && (time() - filemtime($limitFile)) < 60) {
    echo json_encode(["status" => "error", "message" => "Слишком частые запросы. Подождите минуту."]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["status" => "error", "message" => "Неверный метод запроса"]);
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    echo json_encode(["status" => "error", "message" => "Ошибка проверки безопасности. Обновите страницу."]);
    exit;
}

$name    = isset($_POST['name'])    ? strip_tags(trim($_POST['name']))    : '';
$phone   = isset($_POST['phone'])   ? strip_tags(trim($_POST['phone']))   : '';
$service = isset($_POST['service']) ? strip_tags(trim($_POST['service'])) : '';

if (empty($name) || empty($phone) || empty($service)) {
    echo json_encode(["status" => "error", "message" => "Заполните имя, телефон и выберите услугу"]);
    exit;
}
if (mb_strlen($name) > 100) {
    echo json_encode(["status" => "error", "message" => "Имя слишком длинное"]);
    exit;
}
$phoneClean = preg_replace('/[^\d+]/', '', $phone);
if (strlen($phoneClean) < 9 || strlen($phoneClean) > 15) {
    echo json_encode(["status" => "error", "message" => "Некорректный номер телефона"]);
    exit;
}

$message  = "🔥 *Новая заявка с сайта!*\n\n";
$message .= "👤 *Имя:* " . $name . "\n";
$message .= "📞 *Телефон:* " . $phone . "\n";
$message .= "🛠 *Услуга:* " . $service . "\n";
$message .= "🌐 _Источник: сайт DETAILING STD_";

$hasPhoto = isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK;
$photoPath = null;
$mime = null;
$fileName = null;

if ($hasPhoto) {
    $file = $_FILES['photo'];
    $maxSize = 5 * 1024 * 1024;
    if ($file['size'] > $maxSize) {
        echo json_encode(["status" => "error", "message" => "Фото слишком большое (макс. 5 МБ)"]);
        exit;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array($mime, $allowedMime, true)) {
        echo json_encode(["status" => "error", "message" => "Недопустимый тип файла. Только изображения."]);
        exit;
    }
    $photoPath = $file['tmp_name'];
    $fileName = $file['name'];
}

if ($hasPhoto) {
    $url = "https://api.telegram.org/bot" . $botToken . "/sendPhoto";
    $postFields = [
        'chat_id' => $chatId,
        'caption' => $message,
        'parse_mode' => 'Markdown',
        'photo' => new CURLFile($photoPath, $mime, $fileName)
    ];
} else {
    $url = "https://api.telegram.org/bot" . $botToken . "/sendMessage";
    $postFields = [
        'chat_id' => $chatId,
        'text' => $message,
        'parse_mode' => 'Markdown'
    ];
}

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
curl_setopt($ch, CURLOPT_TIMEOUT, 20);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = json_decode($response, true);
if (isset($result['ok']) && $result['ok'] === true) {
    touch($limitFile);
    echo json_encode(["status" => "success", "message" => "Заявка отправлена!"]);
} else {
    file_put_contents(__DIR__ . '/send.log', date('Y-m-d H:i:s') . ' ERROR HTTP ' . $httpCode . ' ' . $response . PHP_EOL, FILE_APPEND);
    echo json_encode(["status" => "error", "message" => "Ошибка отправки. Попробуйте позже."]);
}
?>
