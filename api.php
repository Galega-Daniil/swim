<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$file = __DIR__ . '/data.json';
$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0775, true);

$default = [
    'distance' => '',
    'show_cover' => false,
    'cover_url' => '',
    'show_clock' => true,
    'sort_by_place' => false,
    'timer_running' => false,
    'timer_start' => 0,
    'timer_elapsed' => 0,
    'edit_deadline' => 0,
    'fifth_triggered' => false,
    'heats' => [],
    'current_heat_index' => 0,
    'swimmers' => [
        ['id' => 1, 'lane' => 1, 'name' => 'Иванов Алексей', 'time' => '—'],
        ['id' => 2, 'lane' => 2, 'name' => 'Петров Дмитрий', 'time' => '—']
    ]
];

if (!file_exists($file)) {
    file_put_contents($file, json_encode($default, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

$state = json_decode(file_get_contents($file), true);
if (!is_array($state) || !isset($state['swimmers'])) {
    $state = $default;
}

function parseProtocolText($text) {
    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1251');
    }
    $lines = preg_split('/\r\n|\r|\n/', $text);
    $heats = [];
    $currentTitle = 'Заплыв 1';
    $currentSwimmers = [];
    $autoLane = 1;

    foreach ($lines as $rawLine) {
        $line = trim(preg_replace('/\s+/u', ' ', $rawLine));
        if ($line === '') continue;

        // Определяем заголовок нового заплыва или дистанции
        if (preg_match('/^(заплыв|heat|серия|дистанция)\b/iu', $line)) {
            if (!empty($currentSwimmers)) {
                $heats[] = ['title' => $currentTitle, 'swimmers' => $currentSwimmers];
                $currentSwimmers = [];
                $autoLane = 1;
            }
            $currentTitle = $line;
            continue;
        }

        $lane = null;
        $name = '';

        // Вариант 1: CSV / разделители ; , или табуляция
        if (preg_match('/[;,\t]/', $rawLine)) {
            $parts = preg_split('/[;,\t]/', trim($rawLine));
            if (count($parts) >= 2 && is_numeric(trim($parts[0]))) {
                $lane = (int)trim($parts[0]);
                $name = trim($parts[1]);
            } else {
                $name = trim($parts[0]);
            }
        }
        // Вариант 2: PDF строка вида "1 Иванов Алексей 2010 ..." или "1. Иванов Алексей"
        elseif (preg_match('/^(\d{1,2})[\.\)\s]+([А-ЯЁA-Z][а-яёa-zA-Z\-\s\.]{2,45})/u', $line, $m)) {
            $lane = (int)$m[1];
            // Убираем год рождения или разряд в конце, если попали
            $name = trim(preg_replace('/\b(19|20)\d{2}\b.*$/u', '', $m[2]));
        }
        // Вариант 3: просто строка с ФИО (для простого TXT списка)
        elseif (!preg_match('/^(дорожка|дор|фио|участник|место|время|год|разряд|команда|№)/iu', $line)) {
            $name = $line;
        }

        if ($name !== '' && mb_strlen($name) >= 3) {
            if ($lane === null) $lane = $autoLane;
            $currentSwimmers[] = [
                'id' => (int)(microtime(true) * 1000) + count($heats) * 100 + $autoLane,
                'lane' => $lane,
                'name' => $name,
                'time' => '—'
            ];
            $autoLane++;
        }
    }

    if (!empty($currentSwimmers)) {
        $heats[] = ['title' => $currentTitle, 'swimmers' => $currentSwimmers];
    }
    return $heats;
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
    $tmpPath = $_FILES['protocol']['tmp_name'];
    $ext = strtolower(pathinfo($_FILES['protocol']['name'], PATHINFO_EXTENSION));
    $content = '';

    if ($ext === 'pdf') {
        $cmd = 'pdftotext -layout ' . escapeshellarg($tmpPath) . ' - 2>/dev/null';
        $content = shell_exec($cmd) ?: '';
    } else {
        $content = file_get_contents($tmpPath);
    }

    $heats = parseProtocolText($content);
    if (!empty($heats)) {
        $state['heats'] = $heats;
        $state['current_heat_index'] = 0;
        $state['distance'] = $heats[0]['title'];
        $state['swimmers'] = $heats[0]['swimmers'];
        $state['fifth_triggered'] = false;
        $state['edit_deadline'] = 0;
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
