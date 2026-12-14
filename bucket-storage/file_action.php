<?php

session_start();

require_once __DIR__ . '/config/database.php';

function fileRedirect(
    int $bucketId,
    ?int $folderId,
    string $message,
    string $type = 'success'
): never {
    $_SESSION['flash'] = [
        'message' => $message,
        'type' => $type
    ];

    $url = 'bucket.php?id=' . $bucketId;

    if ($folderId !== null) {
        $url .= '&folder=' . $folderId;
    }

    header('Location: ' . $url);
    exit;
}

// Memastikan lokasi file hanya berada di folder bucket yang benar.
function getStoredFilePath(
    string $storedName,
    int $bucketId
): string|false {

    $expectedFolder = 'bucket_' . $bucketId;

    $storedName = str_replace('\\', '/', $storedName);

    $parts = explode('/', $storedName);

    if (
        count($parts) !== 2 ||
        $parts[0] !== $expectedFolder ||
        !preg_match(
            '/^[a-f0-9]{32}\.(pdf|docx|xlsx|jpg|jpeg)$/i',
            $parts[1]
        )
    ) {
        return false;
    }

    $uploadsRoot = realpath(__DIR__ . '/uploads');

    if ($uploadsRoot === false) {
        return false;
    }

    $fullPath = realpath(
        $uploadsRoot . DIRECTORY_SEPARATOR
        . $expectedFolder . DIRECTORY_SEPARATOR
        . $parts[1]
    );

    if (
        $fullPath === false ||
        !is_file($fullPath) ||
        !str_starts_with(
            $fullPath,
            $uploadsRoot . DIRECTORY_SEPARATOR
            . $expectedFolder . DIRECTORY_SEPARATOR
        )
    ) {
        return false;
    }

    return $fullPath;
}


// =========================
// DOWNLOAD FILE
// =========================

if (($_GET['action'] ?? '') === 'download') {

    $fileId = filter_input(
        INPUT_GET,
        'id',
        FILTER_VALIDATE_INT
    );

    if (!$fileId || $fileId < 1) {
        http_response_code(400);
        exit('ID file tidak valid.');
    }

    $stmt = $pdo->prepare("
        SELECT *
        FROM storage_files
        WHERE id = ?
    ");

    $stmt->execute([$fileId]);

    $file = $stmt->fetch();

    if (!$file) {
        http_response_code(404);
        exit('File tidak ditemukan.');
    }

    $path = getStoredFilePath(
        $file['stored_name'],
        (int) $file['bucket_id']
    );

    if ($path === false) {
        http_response_code(404);
        exit('File fisik tidak ditemukan.');
    }

    $mime = 'application/octet-stream';

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = finfo_file($finfo, $path);
        finfo_close($finfo);

        if ($detectedMime !== false) {
            $mime = $detectedMime;
        }
    }

    $downloadName = str_replace(
        ["\r", "\n", '"', '\\'],
        '_',
        $file['original_name']
    );

    if (ob_get_level() > 0) {
        ob_clean();
    }

    header('Content-Type: ' . $mime);

    header(
        'Content-Disposition: attachment; filename="document"; '
        . "filename*=UTF-8''" . rawurlencode($downloadName)
    );

    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');

    readfile($path);
    exit;
}


// =========================
// DELETE FILE
// =========================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !isset($_SESSION['csrf_token']) ||
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        header('Location: index.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    $bucketId = filter_var(
        $_POST['bucket_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $fileId = filter_var(
        $_POST['file_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $folderRaw = trim((string) ($_POST['folder_id'] ?? ''));

    $folderId = null;

    if ($folderRaw !== '') {
        $folderId = filter_var(
            $folderRaw,
            FILTER_VALIDATE_INT
        );

        if (!$folderId || $folderId < 1) {
            header('Location: index.php');
            exit;
        }
    }

    if (
        $action !== 'delete' ||
        !$bucketId ||
        $bucketId < 1 ||
        !$fileId ||
        $fileId < 1
    ) {
        header('Location: index.php');
        exit;
    }

    try {

        $stmt = $pdo->prepare("
            SELECT *
            FROM storage_files
            WHERE id = ? AND bucket_id = ?
        ");

        $stmt->execute([
            $fileId,
            $bucketId
        ]);

        $file = $stmt->fetch();

        if (!$file) {
            fileRedirect(
                $bucketId,
                $folderId,
                'File tidak ditemukan.',
                'error'
            );
        }

        $path = getStoredFilePath(
            $file['stored_name'],
            $bucketId
        );

        if (
            $path !== false &&
            !unlink($path)
        ) {
            fileRedirect(
                $bucketId,
                $folderId,
                'File fisik gagal dihapus.',
                'error'
            );
        }

        $delete = $pdo->prepare("
            DELETE FROM storage_files
            WHERE id = ? AND bucket_id = ?
        ");

        $delete->execute([
            $fileId,
            $bucketId
        ]);

        fileRedirect(
            $bucketId,
            $folderId,
            'File berhasil dihapus.'
        );

    } catch (PDOException $e) {

        error_log($e->getMessage());

        fileRedirect(
            $bucketId,
            $folderId,
            'Terjadi kesalahan database.',
            'error'
        );
    }
}

header('Location: index.php');
exit;
