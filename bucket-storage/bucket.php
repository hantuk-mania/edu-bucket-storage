<?php

session_start();

require_once __DIR__ . '/config/database.php';

function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatFileSize(int $bytes): string {

    if ($bytes >= 1024 * 1024) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }

    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    }

    return $bytes . ' bytes';
}

// Pastikan ID bucket valid
$bucketId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$bucketId || $bucketId < 1) {
    header('Location: index.php');
    exit;
}

// Ambil informasi bucket
$stmt = $pdo->prepare("
    SELECT *
    FROM buckets
    WHERE id = ?
");

$stmt->execute([$bucketId]);

$bucket = $stmt->fetch();

if (!$bucket) {
    header('Location: index.php');
    exit;
}

// Folder yang sedang dibuka
$folderId = filter_input(
    INPUT_GET,
    'folder',
    FILTER_VALIDATE_INT
);

$currentFolder = null;

// Jika sedang membuka subfolder
if ($folderId) {

    $stmt = $pdo->prepare("
        SELECT *
        FROM storage_folders
        WHERE id = ? AND bucket_id = ?
    ");

    $stmt->execute([
        $folderId,
        $bucketId
    ]);

    $currentFolder = $stmt->fetch();

    if (!$currentFolder) {
        header('Location: bucket.php?id=' . $bucketId);
        exit;
    }
}

// Membuat breadcrumb folder
$breadcrumbs = [];

if ($currentFolder) {

    $cursor = $currentFolder;

    while ($cursor) {

        array_unshift($breadcrumbs, $cursor);

        if ($cursor['parent_id'] === null) {
            break;
        }

        $parentStmt = $pdo->prepare("
            SELECT *
            FROM storage_folders
            WHERE id = ? AND bucket_id = ?
        ");

        $parentStmt->execute([
            $cursor['parent_id'],
            $bucketId
        ]);

        $cursor = $parentStmt->fetch();

        if (count($breadcrumbs) > 100) {
            break;
        }
    }
}

// Ambil folder dalam lokasi saat ini
$parentId = $currentFolder
    ? (int) $currentFolder['id']
    : null;

$folderStmt = $pdo->prepare("
    SELECT
        sf.id,
        sf.name,
        sf.created_at,

        (
            SELECT COUNT(*)
            FROM storage_folders child
            WHERE child.parent_id = sf.id
        ) AS total_subfolders,

        (
            SELECT COUNT(*)
            FROM storage_files files
            WHERE files.folder_id = sf.id
        ) AS total_files

    FROM storage_folders sf

    WHERE sf.bucket_id = :bucket_id
      AND sf.parent_id <=> :parent_id

    ORDER BY sf.name ASC
");

$folderStmt->execute([
    'bucket_id' => $bucketId,
    'parent_id' => $parentId
]);

$folders = $folderStmt->fetchAll();
// Mengambil file pada bucket dan folder yang sedang dibuka
$fileStmt = $pdo->prepare("
    SELECT
        id,
        original_name,
        stored_name,
        file_type,
        file_size,
        uploaded_at
    FROM storage_files
    WHERE bucket_id = ?
      AND folder_id <=> ?
    ORDER BY uploaded_at DESC
");

$fileStmt->execute([
    $bucketId,
    $parentId
]);

$files = $fileStmt->fetchAll();

// Hitung file pada folder yang sedang dibuka
$currentFileCount = 0;

if ($currentFolder) {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM storage_files
        WHERE folder_id = ?
    ");

    $stmt->execute([$currentFolder['id']]);

    $currentFileCount = (int) $stmt->fetchColumn();
}

// Jumlah keseluruhan folder dalam bucket
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM storage_folders
    WHERE bucket_id = ?
");

$stmt->execute([$bucketId]);

$totalBucketFolders = (int) $stmt->fetchColumn();

// Token keamanan
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// Pesan notifikasi
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($bucket['name']) ?> | Bucket Storage</title>

    <link rel="stylesheet" href="assets/css/style.css">

</head>

<body>

<div class="app">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="brand">

            <div class="brand-logo">B</div>

            <div>
                <h2>Bucket Storage</h2>
                <p>Cloud File Management</p>
            </div>

        </div>

        <p class="menu-title">PENYIMPANAN</p>

        <div class="bucket-menu">

            <?php

            $allBuckets = $pdo->query("
                SELECT id, name
                FROM buckets
                ORDER BY id ASC
            ")->fetchAll();

            ?>

            <?php foreach ($allBuckets as $item): ?>

                <a
                    href="bucket.php?id=<?= (int) $item['id'] ?>"
                    class="<?= (
                        (int) $item['id'] === $bucketId
                    ) ? 'active' : '' ?>"
                >

                   <div class="folder-banner-icon">
                        <svg viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="1.6"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H10l2 2h6.5A2.5 2.5 0 0 1 21 9.5v8a2.5 2.5 0 0 1-2.5 2.5h-13A2.5 2.5 0 0 1 3 17.5z"/>
                        </svg>
                    </div>

                    <span class="menu-name">
                        <?= e($item['name']) ?>
                    </span>

                </a>

            <?php endforeach; ?>

        </div>

        <div class="sidebar-bottom">

            <span>Cloud Storage Workspace</span>

            <strong>Project UAS 2026/2027</strong>

            <span>Universitas Pamulang</span>

        </div>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="main">

        <header class="topbar">

            <div>

                <span class="breadcrumb">
                    Workspace / Bucket Storage
                </span>

                <h1>File Manager</h1>

            </div>

            <a href="index.php" class="back-dashboard">
                ← Dashboard
            </a>

        </header>


        <?php if ($flash): ?>

            <div class="alert <?= e($flash['type']) ?>">
                <?= e($flash['message']) ?>
            </div>

        <?php endif; ?>


        <!-- BUCKET INFORMATION -->
        <section class="folder-banner">

            <div>

                <span class="eyebrow">
                    CURRENT BUCKET
                </span>

                <h2><?= e($bucket['name']) ?></h2>

                <p><?= e($bucket['description']) ?></p>

            </div>

            <div class="folder-banner-icon">
                ▣
            </div>

        </section>


        <!-- BREADCRUMB -->
        <section class="breadcrumb-section">

            <a href="bucket.php?id=<?= $bucketId ?>">
                Semua File
            </a>

            <?php foreach ($breadcrumbs as $index => $crumb): ?>

                <span>/</span>

                <?php if ($index === count($breadcrumbs) - 1): ?>

                    <strong><?= e($crumb['name']) ?></strong>

                <?php else: ?>

                    <a href="bucket.php?id=<?= $bucketId ?>&folder=<?= (int) $crumb['id'] ?>">
                        <?= e($crumb['name']) ?>
                    </a>

                <?php endif; ?>

            <?php endforeach; ?>

        </section>


        <!-- FOLDER STATISTICS -->
        <section class="stats">

            <div class="stat-card">

                <span>Total Folder</span>

                <h2><?= $totalBucketFolders ?></h2>

                <small>Folder dalam bucket ini</small>

            </div>

            <div class="stat-card">

                <span>Subfolder</span>

                <h2><?= count($folders) ?></h2>

                <small>Folder pada lokasi sekarang</small>

            </div>

            <div class="stat-card">

                <span>Total File</span>

                <h2>
                    <?= $currentFileCount ?>
                </h2>

                <small>File pada folder sekarang</small>

            </div>

        </section>


        <!-- FOLDER MANAGER -->
        <section class="folder-section">

            <div class="section-heading">

                <div>

                    <span class="eyebrow">
                        FILE ORGANIZATION
                    </span>

                    <h2>
                        <?= $currentFolder
                            ? e($currentFolder['name'])
                            : 'Folder Utama' ?>
                    </h2>

                </div>

                <button
                    type="button"
                    class="btn-primary"
                    onclick="openFolderModal()"
                >
                    + Buat Folder
                </button>

            </div>


            <!-- LIST FOLDER -->
            <?php if (!empty($folders)): ?>

                <div class="folder-list">

                    <?php foreach ($folders as $folder): ?>

                        <div class="folder-row">

                            <a
                                href="bucket.php?id=<?= $bucketId ?>&folder=<?= (int) $folder['id'] ?>"
                                class="folder-main"
                            >

                                <div class="folder-item-icon">
                                    📁
                                </div>

                                <div class="folder-details">

                                    <strong>
                                        <?= e($folder['name']) ?>
                                    </strong>

                                    <span>
                                        <?= (int) $folder['total_subfolders'] ?>
                                        subfolder
                                        ·
                                        <?= (int) $folder['total_files'] ?>
                                        file
                                    </span>

                                </div>

                            </a>


                            <form
                                method="POST"
                                action="folder_action.php"
                                onsubmit="return confirmFolderDelete()"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($csrfToken) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="delete"
                                >

                                <input
                                    type="hidden"
                                    name="bucket_id"
                                    value="<?= $bucketId ?>"
                                >

                                <input
                                    type="hidden"
                                    name="folder_id"
                                    value="<?= (int) $folder['id'] ?>"
                                >

                                <button
                                    type="submit"
                                    class="btn-folder-delete"
                                    title="Hapus folder kosong"
                                >
                                    Hapus
                                </button>

                            </form>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="folder-empty">

                    <div class="empty-folder-icon">📂</div>

                    <h3>Belum ada folder</h3>

                    <p>
                        Buat folder pertama untuk mulai
                        mengorganisasi dokumen kamu.
                    </p>

                    <button
                        type="button"
                        class="btn-primary"
                        onclick="openFolderModal()"
                    >
                        Buat Folder Pertama
                    </button>

                </div>

            <?php endif; ?>


            
<!-- AREA UPLOAD FILE -->

<section class="upload-section">

    <div class="section-heading">

        <div>
            <span class="eyebrow">DOCUMENT MANAGEMENT</span>
            <h2>Unggah Dokumen</h2>
        </div>

    </div>


    <form
        method="POST"
        action="upload_action.php"
        enctype="multipart/form-data"
        id="uploadForm"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($csrfToken) ?>"
        >

        <input
            type="hidden"
            name="bucket_id"
            value="<?= $bucketId ?>"
        >

        <input
            type="hidden"
            name="folder_id"
            value="<?= $currentFolder
                ? (int) $currentFolder['id']
                : '' ?>"
        >

        <div class="drop-zone" id="dropZone">

            <input
                type="file"
                name="files[]"
                id="fileInput"
                accept=".pdf,.docx,.xlsx,.jpg,.jpeg"
                multiple
                required
            >

            <div class="upload-icon">↑</div>

            <h3>Tarik dan letakkan file di sini</h3>

            <p>
                atau klik untuk memilih dokumen dari komputer
            </p>

            <span>
                PDF, DOCX, XLSX, JPG · Maksimal 10 MB per file
            </span>

            <div id="filePreview"></div>

        </div>

        <button
            type="submit"
            class="btn-primary upload-submit"
            id="uploadSubmit"
        >
            ↑ Unggah File
        </button>

        <p
            id="uploadStatus"
            class="upload-status"
            aria-live="polite"
        ></p>

    </form>

</section>


<!-- DAFTAR FILE -->

<section class="stored-files-section">

    <div class="section-heading">

        <div>
            <span class="eyebrow">STORED DOCUMENTS</span>
            <h2>Daftar File</h2>
        </div>

        <span class="bucket-total">
            <?= count($files) ?> File
        </span>

    </div>


    <?php if (!empty($files)): ?>

        <div class="stored-file-list">

            <?php foreach ($files as $file): ?>

                <div class="stored-file-row">

                    <div class="stored-file-info">

                        <div class="stored-file-icon">
                            <?= strtolower(pathinfo(
                                $file['original_name'],
                                PATHINFO_EXTENSION
                            )) === 'pdf' ? 'PDF' : 'DOC' ?>
                        </div>

                        <div class="stored-file-details">

                            <strong>
                                <?= e($file['original_name']) ?>
                            </strong>

                            <span>
                                <?= e(strtoupper(pathinfo(
                                    $file['original_name'],
                                    PATHINFO_EXTENSION
                                ))) ?>
                                ·
                                <?= formatFileSize((int) $file['file_size']) ?>
                            </span>

                            <small>
                                <?= e(date(
                                    'd M Y, H:i',
                                    strtotime($file['uploaded_at'])
                                )) ?>
                            </small>

                        </div>

                    </div>


                    <div class="stored-file-actions">

                        <a
                            href="file_action.php?action=download&id=<?= (int) $file['id'] ?>"
                            class="btn-download"
                        >
                            Download
                        </a>


                        <form
                            method="POST"
                            action="file_action.php"
                            onsubmit="return confirmFileDelete()"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($csrfToken) ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="delete"
                            >

                            <input
                                type="hidden"
                                name="bucket_id"
                                value="<?= $bucketId ?>"
                            >

                            <input
                                type="hidden"
                                name="folder_id"
                                value="<?= $currentFolder
                                    ? (int) $currentFolder['id']
                                    : '' ?>"
                            >

                            <input
                                type="hidden"
                                name="file_id"
                                value="<?= (int) $file['id'] ?>"
                            >

                            <button
                                type="submit"
                                class="btn-file-delete"
                            >
                                Hapus
                            </button>

                        </form>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="folder-empty">

            <div class="empty-folder-icon">📄</div>

            <h3>Belum ada dokumen</h3>

            <p>
                File yang kamu unggah ke lokasi ini
                akan ditampilkan di sini.
            </p>

        </div>

    <?php endif; ?>

</section>


        <footer class="footer">

            <span>
                Bucket Storage © <?= date('Y') ?>
            </span>

            <span>
                Cloud Computing - Universitas Pamulang
            </span>

        </footer>

    </main>

</div>


<!-- MODAL CREATE FOLDER -->
<dialog id="folderModal" class="bucket-dialog">

    <form
        method="POST"
        action="folder_action.php"
    >

        <div class="modal-header">

            <div>

                <span class="eyebrow">
                    FOLDER MANAGEMENT
                </span>

                <h2>Buat Folder Baru</h2>

            </div>

            <button
                type="button"
                class="modal-close"
                onclick="closeFolderModal()"
            >
                &times;
            </button>

        </div>


        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($csrfToken) ?>"
        >

        <input
            type="hidden"
            name="action"
            value="create"
        >

        <input
            type="hidden"
            name="bucket_id"
            value="<?= $bucketId ?>"
        >

        <input
            type="hidden"
            name="parent_id"
            value="<?= $currentFolder
                ? (int) $currentFolder['id']
                : '' ?>"
        >


        <div class="form-group">

            <label for="folderName">
                Nama Folder
            </label>

            <input
                type="text"
                name="name"
                id="folderName"
                maxlength="150"
                placeholder="Contoh: Data_Mahasiswa"
                required
            >

            <small>
                Maksimal 150 karakter. Tanda garis miring
                tidak diperbolehkan.
            </small>

        </div>


        <div class="modal-actions">

            <button
                type="button"
                class="btn-cancel"
                onclick="closeFolderModal()"
            >
                Batal
            </button>

            <button
                type="submit"
                class="btn-primary"
            >
                Simpan Folder
            </button>

        </div>

    </form>

</dialog>


<script>
// ================================
// FOLDER MODAL
// ================================
const folderModal = document.getElementById('folderModal');

function openFolderModal() {
    if (folderModal) folderModal.showModal();
}

function closeFolderModal() {
    if (folderModal) folderModal.close();
}

function confirmFolderDelete() {
    return confirm('Yakin ingin menghapus folder kosong ini?');
}

function confirmFileDelete() {
    return confirm('Yakin ingin menghapus file ini secara permanen?');
}

if (folderModal) {
    folderModal.addEventListener('click', function (event) {
        if (event.target === folderModal) {
            folderModal.close();
        }
    });
}

// ================================
// UPLOAD: PICKER, DRAG & DROP
// ================================
const dropZone = document.getElementById('dropZone');
const fileInput = document.getElementById('fileInput');
const filePreview = document.getElementById('filePreview');
const uploadForm = document.getElementById('uploadForm');
const uploadSubmit = document.getElementById('uploadSubmit');
const uploadStatus = document.getElementById('uploadStatus');

function isFileDrag(event) {
    if (!event.dataTransfer) return false;
    return Array.from(event.dataTransfer.types || []).includes('Files');
}

function showSelectedFiles() {
    if (!fileInput || !filePreview) return;

    filePreview.replaceChildren();
    const files = Array.from(fileInput.files || []);
    if (files.length === 0) return;

    const heading = document.createElement('strong');
    heading.textContent = files.length + ' file dipilih';
    filePreview.appendChild(heading);

    files.forEach(function (file) {
        const item = document.createElement('div');
        item.textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
        filePreview.appendChild(item);
    });

    if (uploadStatus) {
        uploadStatus.textContent = 'File siap diunggah. Tekan tombol Unggah File.';
    }
}

if (dropZone && fileInput) {
    // Klik area upload membuka pemilih file. Pengecekan target mencegah loop klik.
    dropZone.addEventListener('click', function (event) {
        if (event.target !== fileInput) {
            fileInput.click();
        }
    });

    fileInput.addEventListener('change', showSelectedFiles);
}

// Tangkap drag file di tingkat dokumen agar browser tidak membuka file.
// File hanya diterima jika dilepas di dalam #dropZone.
document.addEventListener('dragenter', function (event) {
    if (!isFileDrag(event)) return;
    event.preventDefault();

    const target = document.elementFromPoint(event.clientX, event.clientY);
    const insideZone = !!(target && target.closest && target.closest('#dropZone'));
    if (dropZone) dropZone.classList.toggle('drag-active', insideZone);
}, true);

document.addEventListener('dragover', function (event) {
    if (!isFileDrag(event)) return;
    event.preventDefault();

    const target = document.elementFromPoint(event.clientX, event.clientY);
    const insideZone = !!(target && target.closest && target.closest('#dropZone'));
    if (dropZone) dropZone.classList.toggle('drag-active', insideZone);
}, true);

document.addEventListener('dragleave', function (event) {
    if (!isFileDrag(event)) return;
    if (!event.relatedTarget && dropZone) {
        dropZone.classList.remove('drag-active');
    }
}, true);

document.addEventListener('drop', function (event) {
    if (!isFileDrag(event)) return;

    // Wajib mencegah perilaku default browser membuka file.
    event.preventDefault();

    const target = document.elementFromPoint(event.clientX, event.clientY) || event.target;
    const insideZone = !!(target && target.closest && target.closest('#dropZone'));

    if (dropZone) dropZone.classList.remove('drag-active');

    if (!insideZone || !fileInput) {
        if (uploadStatus) {
            uploadStatus.textContent = 'Lepaskan file tepat di dalam kotak upload.';
        }
        return;
    }

    const droppedFiles = Array.from(event.dataTransfer.files || []);
    if (droppedFiles.length === 0) return;

    // Pindahkan file hasil drop ke input file agar ikut terkirim melalui form.
    const transfer = new DataTransfer();
    droppedFiles.forEach(function (file) {
        transfer.items.add(file);
    });
    fileInput.files = transfer.files;

    showSelectedFiles();
}, true);

// Mencegah file yang dilepas di luar kotak upload membuka halaman browser.
document.addEventListener('dragover', function (event) {
    if (isFileDrag(event)) event.preventDefault();
}, false);

document.addEventListener('drop', function (event) {
    if (isFileDrag(event)) event.preventDefault();
}, false);

// ================================
// LOADING SAAT FORM DIKIRIM
// ================================
if (uploadForm) {
    uploadForm.addEventListener('submit', function (event) {
        if (!fileInput || fileInput.files.length === 0) {
            event.preventDefault();
            alert('Silakan pilih atau tarik file terlebih dahulu.');
            return;
        }

        if (uploadSubmit) {
            uploadSubmit.disabled = true;
            uploadSubmit.classList.add('is-loading');
            uploadSubmit.textContent = 'Sedang Mengunggah...';
        }

        if (uploadStatus) {
            uploadStatus.textContent = 'File sedang dikirim ke server. Jangan tutup halaman ini.';
        }
    });
}
</script>

</body>
</html>
