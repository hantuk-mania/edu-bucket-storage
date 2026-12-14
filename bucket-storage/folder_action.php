<?php

session_start();

require_once __DIR__ . '/config/database.php';

function backToBucket(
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

    if ($folderId !== null && $folderId > 0) {
        $url .= '&folder=' . $folderId;
    }

    header('Location: ' . $url);
    exit;
}

function validFolderName(string $name): bool {
    return $name !== ''
        && $name !== '.'
        && $name !== '..'
        && preg_match('/^.{1,150}$/us', $name) === 1
        && preg_match('/[\x00-\x1F\x7F\/\\\\]/u', $name) !== 1;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Validasi token keamanan
$token = $_POST['csrf_token'] ?? '';

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($token) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    $_SESSION['flash'] = [
        'message' => 'Permintaan tidak valid.',
        'type' => 'error'
    ];

    header('Location: index.php');
    exit;
}

$action = $_POST['action'] ?? '';

$bucketId = filter_var(
    $_POST['bucket_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$bucketId || $bucketId < 1) {
    header('Location: index.php');
    exit;
}

try {

    // Memastikan bucket tersedia
    $checkBucket = $pdo->prepare(
        "SELECT id FROM buckets WHERE id = ?"
    );

    $checkBucket->execute([$bucketId]);

    if (!$checkBucket->fetch()) {
        header('Location: index.php');
        exit;
    }

    // CREATE FOLDER
    if ($action === 'create') {

        $name = trim($_POST['name'] ?? '');

        $parentRaw = trim((string) ($_POST['parent_id'] ?? ''));

        $parentId = null;

        if ($parentRaw !== '') {

            $parentId = filter_var(
                $parentRaw,
                FILTER_VALIDATE_INT
            );

            if (!$parentId || $parentId < 1) {
                backToBucket(
                    $bucketId,
                    null,
                    'Folder induk tidak valid.',
                    'error'
                );
            }

            // Pastikan folder induk berada di bucket yang sama
            $checkParent = $pdo->prepare("
                SELECT id
                FROM storage_folders
                WHERE id = ? AND bucket_id = ?
            ");

            $checkParent->execute([
                $parentId,
                $bucketId
            ]);

            if (!$checkParent->fetch()) {
                backToBucket(
                    $bucketId,
                    null,
                    'Folder induk tidak ditemukan.',
                    'error'
                );
            }
        }

        if (!validFolderName($name)) {
            backToBucket(
                $bucketId,
                $parentId,
                'Nama folder tidak valid. Maksimal 150 karakter dan tidak boleh mengandung garis miring.',
                'error'
            );
        }

        // Cek nama ganda dalam folder induk yang sama
        $duplicate = $pdo->prepare("
            SELECT id
            FROM storage_folders
            WHERE bucket_id = ?
              AND name = ?
              AND parent_id <=> ?
            LIMIT 1
        ");

        $duplicate->execute([
            $bucketId,
            $name,
            $parentId
        ]);

        if ($duplicate->fetch()) {
            backToBucket(
                $bucketId,
                $parentId,
                'Nama folder sudah digunakan di lokasi ini.',
                'error'
            );
        }

        $insert = $pdo->prepare("
            INSERT INTO storage_folders
                (bucket_id, parent_id, name)
            VALUES
                (?, ?, ?)
        ");

        $insert->execute([
            $bucketId,
            $parentId,
            $name
        ]);

        backToBucket(
            $bucketId,
            $parentId,
            'Folder berhasil dibuat.'
        );
    }


    // DELETE FOLDER
    if ($action === 'delete') {

        $folderId = filter_var(
            $_POST['folder_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$folderId || $folderId < 1) {
            backToBucket(
                $bucketId,
                null,
                'ID folder tidak valid.',
                'error'
            );
        }

        // Ambil data folder
        $stmt = $pdo->prepare("
            SELECT id, parent_id, name
            FROM storage_folders
            WHERE id = ? AND bucket_id = ?
        ");

        $stmt->execute([
            $folderId,
            $bucketId
        ]);

        $folder = $stmt->fetch();

        if (!$folder) {
            backToBucket(
                $bucketId,
                null,
                'Folder tidak ditemukan.',
                'error'
            );
        }

        $parentId = $folder['parent_id'] !== null
            ? (int) $folder['parent_id']
            : null;

        // Cek subfolder
        $childStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM storage_folders
            WHERE parent_id = ?
        ");

        $childStmt->execute([$folderId]);

        $totalChildren = (int) $childStmt->fetchColumn();

        // Cek file di dalam folder
        $fileStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM storage_files
            WHERE folder_id = ?
        ");

        $fileStmt->execute([$folderId]);

        $totalFiles = (int) $fileStmt->fetchColumn();

        // Folder harus kosong sebelum dihapus
        if ($totalChildren > 0 || $totalFiles > 0) {
            backToBucket(
                $bucketId,
                $parentId,
                'Folder belum kosong. Hapus subfolder dan file di dalamnya terlebih dahulu.',
                'error'
            );
        }

        $delete = $pdo->prepare("
            DELETE FROM storage_folders
            WHERE id = ? AND bucket_id = ?
        ");

        $delete->execute([
            $folderId,
            $bucketId
        ]);

        backToBucket(
            $bucketId,
            $parentId,
            'Folder berhasil dihapus.'
        );
    }

    header('Location: index.php');
    exit;

} catch (PDOException $e) {

    error_log($e->getMessage());

    backToBucket(
        $bucketId,
        null,
        'Terjadi kesalahan database saat mengelola folder.',
        'error'
    );
}
