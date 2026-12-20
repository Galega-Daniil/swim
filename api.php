<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$file = __DIR__ . '/data.json';
$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0775, true);

$default = [
    'distance' => 'Заплыв 1',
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
    'swimmers' => []
];

if (!file_exists($file)) {
    file_put_contents($file, json_encode($default, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

$state = json_decode(file_get_contents($file), true);
if (!is_array($state)) $state = $default;

function parseProtocolText($text) {
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
    if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1251');
    } elseif (function_exists('iconv') && @iconv('UTF-8', 'UTF-8', $text) === false) {
        $text = @iconv('Windows-1251', 'UTF-8//IGNORE', $text);
    }

    $lines = preg_split('/\r\n|\r|\n/', $text);
    $heats = [];
    $currentTitle = 'Заплыв 1';
    $currentSwimmers = [];
    $autoLane = 1;

    foreach ($lines as $rawLine) {
        $clean = trim(str_replace(["\r", "\n"], '', $rawLine), " \t;,");
        if ($clean === '') continue;

        // Если в строке есть слово Заплыв, Дистанция, Серия или Heat — начинаем новый заплыв
        if (preg_match('/(заплыв|дистанция|серия|heat)/iu', $clean) && !preg_match('/^\d+[;,\t]/', $clean)) {
            if (!empty($currentSwimmers)) {
                $heats[] = ['title' => $currentTitle, 'swimmers' => $currentSwimmers];
                $currentSwimmers = [];
                $autoLane = 1;
            }
            $currentTitle = $clean;
            continue;
        }

        $lane = null;
        $name = '';

        if (preg_match('/[;,\t]/', $rawLine)) {
            $parts = preg_split('/[;,\t]/', trim($rawLine));
            if (count($parts) >= 2 && is_numeric(trim($parts[0]))) {
                $lane = (int)trim($parts[0]);
                $name = trim($parts[1]);
            } else {
                $name = trim($parts[0]);
            }
        } elseif (preg_match('/^(\d{1,2})[\.\)\s]+(.+)/u', $clean, $m)) {
            $lane = (int)$m[1];
            $name = trim(preg_replace('/\b(19|20)\d{2}\b.*$/u', '', $m[2]));
        } else {
            $name = $clean;
        }

        if ($name !== '' && strlen($name) >= 2) {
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
    $content = ($ext === 'pdf') ? (shell_exec('pdftotext -layout ' . escapeshellarg($tmpPath) . ' - 2>/dev/null') ?: '') : file_get_contents($tmpPath);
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
