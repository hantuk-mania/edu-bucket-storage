<?php

session_start();

require_once __DIR__ . '/config/database.php';

// Redirect dengan pesan
function redirectWithMessage(
    string $message,
    string $type = 'success',
    ?int $bucketId = null
): never {
    $_SESSION['flash'] = [
        'message' => $message,
        'type' => $type
    ];

    $url = 'index.php';

    if ($bucketId !== null) {
        $url .= '?bucket=' . $bucketId;
    }

    header('Location: ' . $url);
    exit;
}

// Hanya menerima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Validasi CSRF
$token = $_POST['csrf_token'] ?? '';

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($token) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    redirectWithMessage('Permintaan tidak valid. Silakan coba lagi.', 'error');
}

$action = $_POST['action'] ?? '';

try {

    // CREATE BUCKET
    if ($action === 'create') {

        $name = strtolower(trim($_POST['name'] ?? ''));
        $description = trim($_POST['description'] ?? '');

        if ($name === '') {
            redirectWithMessage('Nama bucket wajib diisi.', 'error');
        }

        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,98}$/', $name)) {
            redirectWithMessage(
                'Nama bucket hanya boleh berisi huruf kecil, angka, tanda hubung, dan underscore.',
                'error'
            );
        }

        if (strlen($description) > 5000) {
            redirectWithMessage('Deskripsi terlalu panjang.', 'error');
        }

        $stmt = $pdo->prepare("
            INSERT INTO buckets (name, description)
            VALUES (:name, :description)
        ");

        $stmt->execute([
            'name' => $name,
            'description' => $description
        ]);

        $newId = (int) $pdo->lastInsertId();

        redirectWithMessage(
            'Bucket berhasil ditambahkan.',
            'success',
            $newId
        );
    }


    // UPDATE BUCKET
    if ($action === 'update') {

        $id = filter_var(
            $_POST['bucket_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $name = strtolower(trim($_POST['name'] ?? ''));
        $description = trim($_POST['description'] ?? '');

        if (!$id || $id < 1) {
            redirectWithMessage('ID bucket tidak valid.', 'error');
        }

        if ($name === '') {
            redirectWithMessage('Nama bucket wajib diisi.', 'error', $id);
        }

        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,98}$/', $name)) {
            redirectWithMessage(
                'Format nama bucket tidak valid.',
                'error',
                $id
            );
        }

        if (strlen($description) > 5000) {
            redirectWithMessage('Deskripsi terlalu panjang.', 'error', $id);
        }

        $stmt = $pdo->prepare("
            UPDATE buckets
            SET name = :name,
                description = :description
            WHERE id = :id
        ");

        $stmt->execute([
            'name' => $name,
            'description' => $description,
            'id' => $id
        ]);

        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare(
                "SELECT id FROM buckets WHERE id = ?"
            );
            $check->execute([$id]);

            if (!$check->fetch()) {
                redirectWithMessage(
                    'Bucket tidak ditemukan.',
                    'error'
                );
            }
        }

        redirectWithMessage(
            'Bucket berhasil diperbarui.',
            'success',
            $id
        );
    }


    // DELETE BUCKET
    if ($action === 'delete') {

        $id = filter_var(
            $_POST['bucket_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$id || $id < 1) {
            redirectWithMessage('ID bucket tidak valid.', 'error');
        }

        $stmt = $pdo->prepare("
            DELETE FROM buckets
            WHERE id = ?
        ");

        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            redirectWithMessage(
                'Bucket tidak ditemukan.',
                'error'
            );
        }

        redirectWithMessage(
            'Bucket berhasil dihapus.',
            'success'
        );
    }

    redirectWithMessage('Aksi tidak dikenali.', 'error');

} catch (PDOException $e) {

    // Duplicate name
    if ($e->getCode() === '23000') {
        redirectWithMessage(
            'Nama bucket sudah digunakan. Gunakan nama lain.',
            'error'
        );
    }

    error_log($e->getMessage());

    redirectWithMessage(
        'Terjadi kesalahan database. Silakan periksa kembali.',
        'error'
    );
}
