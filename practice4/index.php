<?php

declare(strict_types=1);

require __DIR__ . '/MysqlSessionHandler.php';
require __DIR__ . '/PdfDocuments.php';

const SESSION_TTL = 1800;
const THEMES = ['light', 'dark', 'contrast'];
const LANGUAGES = ['ru' => 'Русский', 'en' => 'English'];

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function failRequest(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    exit($message);
}

function finishSession(): void
{
    if (!session_write_close()) {
        throw new RuntimeException('Could not save the session.');
    }
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    failRequest(405, 'Method not allowed.');
}

try {
    $db = new mysqli('db', 'user', 'password', 'appDB');
    $db->set_charset('utf8mb4');
    session_name('LAMPSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/practice4/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_set_save_handler(new MysqlSessionHandler($db, SESSION_TTL), true);
    if (!session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'use_trans_sid' => 0,
        'gc_maxlifetime' => SESSION_TTL,
        'gc_probability' => 1,
        'gc_divisor' => 100,
        'cache_limiter' => '',
    ])) {
        throw new RuntimeException('Could not start the session.');
    }

    $documents = new PdfDocuments($db, MysqlSessionHandler::storageKey(session_id()));
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > PdfDocuments::MAX_BYTES) {
            finishSession();
            failRequest(413, 'File is too large / Файл превышает допустимый размер.');
        }
        $token = $_POST['csrf'] ?? null;
        if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
            finishSession();
            failRequest(403, 'Invalid form token / Недействительный токен формы.');
        }

        switch ($_POST['action'] ?? '') {
            case 'preferences':
                $login = is_string($_POST['login'] ?? null) ? trim($_POST['login']) : '';
                $theme = $_POST['theme'] ?? null;
                $language = $_POST['language'] ?? null;
                if (preg_match('/\A[\p{L}\p{N}_.-]{1,32}\z/u', $login)
                    && in_array($theme, THEMES, true)
                    && is_string($language) && isset(LANGUAGES[$language])) {
                    $_SESSION['preferences'] = compact('login', 'theme', 'language');
                    $_SESSION['message'] = 'saved';
                } else {
                    $_SESSION['message'] = 'invalid_settings';
                }
                break;
            case 'upload':
                $_SESSION['message'] = $documents->save($_FILES['pdf'] ?? []) ? 'uploaded' : 'invalid_pdf';
                break;
            default:
                finishSession();
                failRequest(400, 'Unknown action.');
        }

        finishSession();
        header('Location: /practice4/index.php', true, 303);
        exit;
    }

    if (isset($_GET['download'])) {
        $id = $_GET['download'];
        $file = is_string($id) && preg_match('/\A[a-f0-9]{32}\z/', $id) ? $documents->find($id) : null;
        finishSession();
        if ($file === null) {
            failRequest(404, 'Document not found / Документ не найден.');
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . $file['byte_size']);
        header("Content-Disposition: attachment; filename=\"document.pdf\"; filename*=UTF-8''"
            . rawurlencode($file['filename']));
        if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
            echo $file['contents'];
        }
        exit;
    }

    $preferences = $_SESSION['preferences'] ?? ['login' => '', 'theme' => 'light', 'language' => 'ru'];
    $message = $_SESSION['message'] ?? null;
    unset($_SESSION['message']);
    $token = $_SESSION['csrf'];
    $files = $documents->list();
    finishSession();
} catch (mysqli_sql_exception | RuntimeException $error) {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_abort();
    }
    error_log($error->getMessage());
    failRequest(503, 'Service unavailable / Сервис временно недоступен.');
}

$language = $preferences['language'];
$text = (require __DIR__ . '/messages.php')[$language];
header('Content-Type: text/html; charset=UTF-8');
header('Content-Language: ' . $language);
?>
<!doctype html>
<html lang="<?= escape($language) ?>" data-theme="<?= escape($preferences['theme']) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= escape($text['title']) ?></title>
    <link rel="stylesheet" href="/practice4/style.css">
</head>
<body>
<main>
    <nav><a href="/index.php"><?= escape($text['home']) ?></a></nav>
    <header>
        <h1><?= escape($text['title']) ?></h1>
        <p><?= escape(sprintf($text['greeting'], $preferences['login'] === '' ? $text['guest'] : $preferences['login'])) ?>
            <?= escape($text['description']) ?></p>
    </header>
    <?php if ($message !== null): ?>
        <p class="notice" role="status"><?= escape($text[$message]) ?></p>
    <?php endif; ?>
    <section>
        <h2><?= escape($text['preferences']) ?></h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= escape($token) ?>">
            <input type="hidden" name="action" value="preferences">
            <div class="preferences">
                <label><?= escape($text['login']) ?>
                    <input type="text" name="login" value="<?= escape($preferences['login']) ?>" maxlength="32" required>
                </label>
                <label><?= escape($text['theme']) ?>
                    <select name="theme">
                        <?php foreach (THEMES as $theme): ?>
                            <option value="<?= escape($theme) ?>" <?= $theme === $preferences['theme'] ? 'selected' : '' ?>><?= escape($text[$theme]) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><?= escape($text['language']) ?>
                    <select name="language">
                        <?php foreach (LANGUAGES as $code => $name): ?>
                            <option value="<?= escape($code) ?>" <?= $code === $language ? 'selected' : '' ?>><?= escape($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <button type="submit"><?= escape($text['save']) ?></button>
        </form>
    </section>
    <section>
        <h2><?= escape($text['files']) ?></h2>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= escape($token) ?>">
            <input type="hidden" name="action" value="upload">
            <label><?= escape($text['file']) ?>
                <input name="pdf" type="file" accept=".pdf,application/pdf" required>
            </label>
            <button type="submit"><?= escape($text['upload']) ?></button>
        </form>
        <?php if ($files === []): ?>
            <p class="muted"><?= escape($text['empty']) ?></p>
        <?php else: ?>
            <ul class="documents">
                <?php foreach ($files as $file): ?>
                    <li>
                        <span><?= escape($file['filename']) ?></span>
                        <a href="?download=<?= escape($file['id']) ?>" aria-label="<?= escape($text['download'] . ' ' . $file['filename']) ?>"><?= escape($text['download']) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
