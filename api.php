<?php
header('Content-Type: application/json; charset=utf-8');
$file = __DIR__ . '/data.json';
$uploadDir = __DIR__ . '/uploads/';

if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

if (!file_exists($file)) {
    $default = [
        'show_cover' => false,
        'cover_url' => '',
        'swimmers' => [
            ['id' => 1, 'lane' => 1, 'name' => 'Иванов Алексей', 'time' => '—', 'score' => 0],
            ['id' => 2, 'lane' => 2, 'name' => 'Петров Дмитрий', 'time' => '—', 'score' => 0]
        ]
    ];
    file_put_contents($file, json_encode($default, JSON_UNESCAPED_UNICODE));
}

$state = json_decode(file_get_contents($file), true);

// Загрузка картинки обложки
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['cover'])) {
    $ext = strtolower(pathinfo($_FILES['cover']['name'], PATHINFO_EXTENSION));
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
        $filename = 'cover_' . time() . '.' . $ext;
        if (move_uploaded_file($_FILES['cover']['tmp_name'], $uploadDir . $filename)) {
            $state['cover_url'] = 'uploads/' . $filename;
            file_put_contents($file, json_encode($state, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
    }
    echo json_encode($state, JSON_UNESCAPED_UNICODE);
    exit;
}

// Загрузка протокола (CSV / TXT)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['protocol'])) {
    $content = file_get_contents($_FILES['protocol']['tmp_name']);
    // Автоконвертация из Windows-1251 (Excel CSV) в UTF-8 при необходимости
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1251');
    }
    $lines = preg_split('/\r\n|\r|\n/', trim($content));
    $newSwimmers = [];
    $autoLane = 1;
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;
        // Разделитель ; , или табуляция
        $parts = preg_split('/[;,\t]/', $line);
        if (count($parts) >= 2 && is_numeric(trim($parts[0]))) {
            $lane = (int)trim($parts[0]);
            $name = trim($parts[1]);
        } else {
            $lane = $autoLane;
            $name = trim($parts[0]);
        }
        if ($name !== '' && mb_strtolower($name) !== 'фио' && mb_strtolower($name) !== 'участник') {
            $newSwimmers[] = [
                'id' => time() . $autoLane . rand(10, 99),
                'lane' => $lane,
                'name' => $name,
                'time' => '—',
                'score' => 0
            ];
            $autoLane++;
        }
    }
    if (!empty($newSwimmers)) {
        $state['swimmers'] = $newSwimmers;
        file_put_contents($file, json_encode($state, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
    echo json_encode($state, JSON_UNESCAPED_UNICODE);
    exit;
}

// Сохранение JSON состояния (баллы, время, переключение обложки)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = file_get_contents('php://input');
    $decoded = json_decode($input, true);
    if ($decoded !== null) {
        file_put_contents($file, json_encode($decoded, JSON_UNESCAPED_UNICODE), LOCK_EX);
        echo json_encode($decoded, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

echo json_encode($state, JSON_UNESCAPED_UNICODE);
