<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$file = __DIR__ . '/data.json';
$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0775, true);

$default = [
    'show_cover' => false,
    'cover_url' => '',
    'show_clock' => true,
    'timer_running' => false,
    'timer_start' => 0,
    'timer_elapsed' => 0,
    'swimmers' => [
        ['id' => 1, 'lane' => 1, 'name' => 'Иванов Алексей', 'time' => '—', 'score' => 0],
        ['id' => 2, 'lane' => 2, 'name' => 'Петров Дмитрий', 'time' => '—', 'score' => 0]
    ]
];

if (!file_exists($file)) {
    file_put_contents($file, json_encode($default, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

$state = json_decode(file_get_contents($file), true);
if (!is_array($state) || !isset($state['swimmers'])) {
    $state = $default;
}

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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['protocol'])) {
    $content = file_get_contents($_FILES['protocol']['tmp_name']);
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1251');
    }
    $lines = preg_split('/\r\n|\r|\n/', trim($content));
    $newSwimmers = [];
    $autoLane = 1;
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;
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
                'id' => (int)(microtime(true) * 1000) + $autoLane,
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $decoded = json_decode(file_get_contents('php://input'), true);
    if (is_array($decoded) && isset($decoded['swimmers'])) {
        file_put_contents($file, json_encode($decoded, JSON_UNESCAPED_UNICODE), LOCK_EX);
        echo json_encode($decoded, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

echo json_encode($state, JSON_UNESCAPED_UNICODE);
