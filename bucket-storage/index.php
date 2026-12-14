<?php

session_start();

require_once __DIR__ . '/config/database.php';

// Fungsi keamanan
function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Token keamanan form
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// Pesan notifikasi
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Ambil semua bucket
$sql = "
    SELECT
        b.id,
        b.name,
        b.description,
        b.created_at,
        COUNT(f.id) AS total_files
    FROM buckets b
    LEFT JOIN storage_files f ON f.bucket_id = b.id
    GROUP BY b.id, b.name, b.description, b.created_at
    ORDER BY b.id ASC
";

$buckets = $pdo->query($sql)->fetchAll();

// Statistik
$totalBuckets = count($buckets);

$totalFolders = (int) $pdo
    ->query("SELECT COUNT(*) FROM storage_folders")
    ->fetchColumn();

$totalFiles = (int) $pdo
    ->query("SELECT COUNT(*) FROM storage_files")
    ->fetchColumn();

// Bucket aktif
$selectedId = filter_input(
    INPUT_GET,
    'bucket',
    FILTER_VALIDATE_INT
);

$selectedBucket = null;

foreach ($buckets as $bucket) {
    if (
        $selectedId &&
        (int) $bucket['id'] === $selectedId
    ) {
        $selectedBucket = $bucket;
        break;
    }
}

if (!$selectedBucket && !empty($buckets)) {
    $selectedBucket = $buckets[0];
}

// Statistik folder bucket aktif
$selectedFolderCount = 0;

if ($selectedBucket) {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM storage_folders
        WHERE bucket_id = ?
    ");

    $stmt->execute([$selectedBucket['id']]);

    $selectedFolderCount = (int) $stmt->fetchColumn();
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Bucket Storage | Cloud Management</title>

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

            <?php foreach ($buckets as $bucket): ?>

                <a
                    href="bucket.php?id=<?= (int) $bucket['id'] ?>"
                    class="bucket-card-link"
                    title="Buka <?= e($bucket['name']) ?>"
                >

                    <span class="menu-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="1.8"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H10l2 2h6.5A2.5 2.5 0 0 1 21 9.5v8a2.5 2.5 0 0 1-2.5 2.5h-13A2.5 2.5 0 0 1 3 17.5z"/>
                    </svg>
                </span>

                    <span class="menu-name">
                        <?= e($bucket['name']) ?>
                    </span>

                    <span class="menu-count">
                        <?= (int) $bucket['total_files'] ?>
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


    <!-- MAIN -->
    <main class="main">

        <header class="topbar">

            <div>

                <span class="breadcrumb">
                    Workspace / Storage
                </span>

                <h1>Dashboard</h1>

            </div>

            <div class="topbar-tools">

            <a href="search.php" class="back-dashboard">
                ⌕ Cari Dokumen
            </a>

            <div class="status">
                ● Database Connected
            </div>

        </header>


        <!-- NOTIFICATION -->
        <?php if ($flash): ?>

            <div class="alert <?= e($flash['type']) ?>">
                <?= e($flash['message']) ?>
            </div>

        <?php endif; ?>


        <!-- WELCOME -->
        <section class="welcome">

            <small>CLOUD STORAGE MANAGEMENT</small>

            <h2>
                Kelola dokumen akademik<br>
                dalam satu tempat.
            </h2>

            <p>
                Simpan, atur, dan kelola seluruh dokumen
                institusi pendidikan dengan mudah.
            </p>

        </section>


        <!-- STATISTICS -->
        <section class="stats">

            <div class="stat-card">

                <span>Total Bucket</span>

                <h2><?= $totalBuckets ?></h2>

                <small>Bucket tersedia</small>

            </div>


            <div class="stat-card">

                <span>Total Folder</span>

                <h2><?= $totalFolders ?></h2>

                <small>Folder tersimpan</small>

            </div>


            <div class="stat-card">

                <span>Total File</span>

                <h2><?= $totalFiles ?></h2>

                <small>Dokumen tersimpan</small>

            </div>

        </section>


        <!-- BUCKET AKTIF -->
        <section>

            <div class="section-heading">

                <div>

                    <span class="eyebrow">
                        STORAGE OVERVIEW
                    </span>

                    <h2>Bucket Aktif</h2>

                </div>

            </div>


            <?php if ($selectedBucket): ?>

                <div class="selected-bucket">

                    <span class="eyebrow">
                        BUCKET TERPILIH
                    </span>

                    <h3>
                        <?= e($selectedBucket['name']) ?>
                    </h3>

                    <p>
                        <?= e($selectedBucket['description']) ?>
                    </p>

                    <div class="selected-stats">

                        <div>

                            <span>Total File</span>

                            <strong>
                                <?= (int) $selectedBucket['total_files'] ?>
                            </strong>

                        </div>

                        <div>

                            <span>Total Folder</span>

                            <strong>
                                <?= $selectedFolderCount ?>
                            </strong>

                        </div>

                    </div>

                </div>

            <?php else: ?>

                <div class="empty">
                    Belum ada bucket tersedia.
                </div>

            <?php endif; ?>

        </section>


        
<!-- DAFTAR BUCKET -->
<section>

    <div class="section-heading">

        <div>
            <span class="eyebrow">YOUR STORAGE</span>
            <h2>Semua Bucket</h2>
        </div>

        <button
            type="button"
            class="btn-primary"
            onclick="openCreateModal()"
        >
            + Tambah Bucket
        </button>

    </div>

    <div class="bucket-grid">

        <?php foreach ($buckets as $bucket): ?>

            <div class="bucket-card">

                <a
                    href="/bucket-storage/bucket.php?id=<?= (int) $bucket['id'] ?>"
                    class="bucket-card-link"
                    aria-label="Buka <?= e($bucket['name']) ?>"
                >

                    <div class="folder-icon">
                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.8"
                             stroke-linecap="round"
                             stroke-linejoin="round">
                            <path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H10l2 2h6.5A2.5 2.5 0 0 1 21 9.5v8a2.5 2.5 0 0 1-2.5 2.5h-13A2.5 2.5 0 0 1 3 17.5z"/>
                        </svg>
                    </div>

                    <h3><?= e($bucket['name']) ?></h3>

                    <p><?= e($bucket['description']) ?></p>

                    <div class="card-footer">
                        <span>Dokumen tersimpan</span>
                        <strong><?= (int) $bucket['total_files'] ?> File</strong>
                    </div>

                </a>

                <div class="bucket-actions">

                    <button
                        type="button"
                        class="btn-edit"
                        data-id="<?= (int) $bucket['id'] ?>"
                        data-name="<?= e($bucket['name']) ?>"
                        data-description="<?= e($bucket['description']) ?>"
                        onclick="openEditModal(this)"
                    >
                        Edit
                    </button>

                    <form
                        method="POST"
                        action="bucket_action.php"
                        onsubmit="return confirmDelete()"
                    >

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($csrfToken) ?>">

                        <input type="hidden"
                               name="action"
                               value="delete">

                        <input type="hidden"
                               name="bucket_id"
                               value="<?= (int) $bucket['id'] ?>">

                        <button type="submit" class="btn-delete">
                            Hapus
                        </button>

                    </form>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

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


<!-- MODAL BUCKET -->
<dialog id="bucketModal" class="bucket-dialog">

    <form
        method="POST"
        action="bucket_action.php"
        id="bucketForm"
    >

        <div class="modal-header">

            <div>

                <span class="eyebrow">
                    STORAGE MANAGEMENT
                </span>

                <h2 id="modalTitle">
                    Tambah Bucket
                </h2>

            </div>

            <button
                type="button"
                class="modal-close"
                onclick="closeModal()"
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
            id="formAction"
            value="create"
        >

        <input
            type="hidden"
            name="bucket_id"
            id="bucketId"
        >


        <div class="form-group">

            <label for="bucketName">
                Nama Bucket
            </label>

            <input
                type="text"
                name="name"
                id="bucketName"
                placeholder="Contoh: bucket-akademik"
                maxlength="100"
                pattern="[a-zA-Z0-9][a-zA-Z0-9_-]*"
                title="Gunakan huruf, angka, tanda hubung, atau underscore."
                required
            >

            <small>
                Gunakan huruf kecil, angka, dan tanda hubung.
            </small>

        </div>


        <div class="form-group">

            <label for="bucketDescription">
                Deskripsi Bucket
            </label>

            <textarea
                name="description"
                id="bucketDescription"
                rows="4"
                maxlength="5000"
                placeholder="Jelaskan fungsi bucket..."
            ></textarea>

        </div>


        <div class="modal-actions">

            <button
                type="button"
                class="btn-cancel"
                onclick="closeModal()"
            >
                Batal
            </button>

            <button
                type="submit"
                class="btn-primary"
                id="submitLabel"
            >
                Simpan Bucket
            </button>

        </div>

    </form>

</dialog>


<script>

const bucketModal = document.getElementById('bucketModal');

const bucketForm = document.getElementById('bucketForm');

const formAction = document.getElementById('formAction');

const bucketId = document.getElementById('bucketId');

const bucketName = document.getElementById('bucketName');

const bucketDescription = document.getElementById('bucketDescription');

const modalTitle = document.getElementById('modalTitle');

const submitLabel = document.getElementById('submitLabel');


function openCreateModal() {

    bucketForm.reset();

    formAction.value = 'create';

    bucketId.value = '';

    modalTitle.textContent = 'Tambah Bucket';

    submitLabel.textContent = 'Simpan Bucket';

    bucketModal.showModal();
}


function openEditModal(button) {

    bucketForm.reset();

    formAction.value = 'update';

    bucketId.value = button.dataset.id;

    bucketName.value = button.dataset.name;

    bucketDescription.value = button.dataset.description;

    modalTitle.textContent = 'Edit Bucket';

    submitLabel.textContent = 'Simpan Perubahan';

    bucketModal.showModal();
}


function closeModal() {

    bucketModal.close();

}


function confirmDelete() {

    return confirm(
        'Yakin ingin menghapus bucket ini? Semua data folder dan catatan file di dalamnya juga akan terhapus.'
    );

}


// Klik area luar modal untuk menutup
bucketModal.addEventListener('click', function(event) {

    if (event.target === bucketModal) {
        bucketModal.close();
    }

});

</script>

</body>
</html>
