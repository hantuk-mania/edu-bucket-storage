<?php

session_start();

require_once __DIR__ . '/config/database.php';

function backUpload(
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
    header('Location: index.php');
    exit;
}

// Identitas bucket
$bucketId = filter_var(
    $_POST['bucket_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$bucketId || $bucketId < 1) {
    header('Location: index.php');
    exit;
}

// Identitas folder
$folderRaw = trim((string) ($_POST['folder_id'] ?? ''));

$folderId = null;

if ($folderRaw !== '') {
    $folderId = filter_var(
        $folderRaw,
        FILTER_VALIDATE_INT
    );

    if (!$folderId || $folderId < 1) {
        backUpload(
            $bucketId,
            null,
            'Folder tidak valid.',
            'error'
        );
    }
}

try {

    // Memastikan bucket tersedia
    $stmt = $pdo->prepare("
        SELECT id FROM buckets WHERE id = ?
    ");

    $stmt->execute([$bucketId]);

    if (!$stmt->fetch()) {
        header('Location: index.php');
        exit;
    }

    // Memastikan folder berada di bucket yang benar
    if ($folderId !== null) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM storage_folders
            WHERE id = ? AND bucket_id = ?
        ");

        $stmt->execute([
            $folderId,
            $bucketId
        ]);

        if (!$stmt->fetch()) {
            backUpload(
                $bucketId,
                null,
                'Folder tidak ditemukan.',
                'error'
            );
        }
    }

    // Validasi file
    if (
        !isset($_FILES['files']) ||
        !is_array($_FILES['files']['name'])
    ) {
        backUpload(
            $bucketId,
            $folderId,
            'Pilih minimal satu file.',
            'error'
        );
    }

    $allowedExtensions = [
        'pdf',
        'docx',
        'xlsx',
        'jpg',
        'jpeg'
    ];

    $allowedMimes = [
        'pdf' => [
            'application/pdf'
        ],

        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream'
        ],

        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream'
        ],

        'jpg' => [
            'image/jpeg'
        ],

        'jpeg' => [
            'image/jpeg'
        ]
    ];

    $maxSize = 10 * 1024 * 1024;

    // Lokasi penyimpanan fisik
    $bucketFolder = 'bucket_' . $bucketId;

    $uploadDirectory = __DIR__
        . '/uploads/'
        . $bucketFolder;

    if (
        !is_dir($uploadDirectory) &&
        !mkdir($uploadDirectory, 0755, true)
    ) {
        backUpload(
            $bucketId,
            $folderId,
            'Folder penyimpanan tidak dapat dibuat.',
            'error'
        );
    }

    $success = 0;
    $errors = [];

    $fileCount = count($_FILES['files']['name']);

    for ($i = 0; $i < $fileCount; $i++) {

        $errorCode = $_FILES['files']['error'][$i];

        $rawName = $_FILES['files']['name'][$i];

        if ($errorCode !== UPLOAD_ERR_OK) {

            $errorMessages = [
                UPLOAD_ERR_INI_SIZE => 'File melebihi batas PHP.',
                UPLOAD_ERR_FORM_SIZE => 'Ukuran file terlalu besar.',
                UPLOAD_ERR_PARTIAL => 'File hanya terunggah sebagian.',
                UPLOAD_ERR_NO_FILE => 'Tidak ada file yang dipilih.',
                UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara tidak tersedia.',
                UPLOAD_ERR_CANT_WRITE => 'File gagal ditulis ke server.',
                UPLOAD_ERR_EXTENSION => 'Upload dihentikan oleh konfigurasi PHP.'
            ];

            $errors[] = $rawName . ': ' .
                ($errorMessages[$errorCode] ?? 'Upload gagal.');

            continue;
        }

        // Nama file asli
        $originalName = basename(
            str_replace('\\', '/', $rawName)
        );

        // Ekstensi
        $extension = strtolower(
            pathinfo($originalName, PATHINFO_EXTENSION)
        );

        if (!in_array($extension, $allowedExtensions, true)) {
            $errors[] = $originalName . ': Format tidak diizinkan.';
            continue;
        }

        // Ukuran file
        $fileSize = (int) $_FILES['files']['size'][$i];

        if ($fileSize <= 0 || $fileSize > $maxSize) {
            $errors[] = $originalName . ': Ukuran harus maksimal 10 MB.';
            continue;
        }

        $tmpName = $_FILES['files']['tmp_name'][$i];

        if (!is_uploaded_file($tmpName)) {
            $errors[] = $originalName . ': File upload tidak valid.';
            continue;
        }

        // Deteksi MIME sebenarnya
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        $mimeType = finfo_file($finfo, $tmpName);

        finfo_close($finfo);

        if (
            !in_array(
                $mimeType,
                $allowedMimes[$extension],
                true
            )
        ) {
            $errors[] = $originalName . ': Isi file tidak sesuai format.';
            continue;
        }

        // Buat nama file unik
        $storedName = bin2hex(random_bytes(16))
            . '.' . $extension;

        $destination = $uploadDirectory
            . '/' . $storedName;

        // Pindahkan file ke server
        if (!move_uploaded_file($tmpName, $destination)) {
            $errors[] = $originalName . ': Gagal menyimpan file.';
            continue;
        }

        try {

            // Simpan informasi ke MySQL
            $insert = $pdo->prepare("
                INSERT INTO storage_files
                (
                    bucket_id,
                    folder_id,
                    original_name,
                    stored_name,
                    file_type,
                    file_size
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $insert->execute([
                $bucketId,
                $folderId,
                $originalName,
                $bucketFolder . '/' . $storedName,
                $mimeType,
                $fileSize
            ]);

            $success++;

        } catch (PDOException $e) {

            // Hapus file fisik jika database gagal
            if (is_file($destination)) {
                unlink($destination);
            }

            error_log($e->getMessage());

            $errors[] = $originalName . ': Gagal menyimpan data database.';
        }
    }

    // Susun notifikasi
    $message = $success . ' file berhasil diunggah.';

    if (!empty($errors)) {
        $message .= ' Gagal: ' . implode(' | ', array_slice($errors, 0, 4));
    }

    if ($success === 0) {
        backUpload(
            $bucketId,
            $folderId,
            $message,
            'error'
        );
    }

    backUpload(
        $bucketId,
        $folderId,
        $message,
        !empty($errors) ? 'error' : 'success'
    );

} catch (PDOException $e) {

    error_log($e->getMessage());

    backUpload(
        $bucketId,
        $folderId,
        'Terjadi kesalahan database.',
        'error'
    );
}
