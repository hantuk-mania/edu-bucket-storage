<?php

require_once __DIR__ . '/config/database.php';

function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatFileSize(int $bytes): string {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }

    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    }

    return $bytes . ' bytes';
}

// Kata kunci pencarian
$keyword = trim((string) ($_GET['q'] ?? ''));

// Batasi panjang pencarian
$keyword = substr($keyword, 0, 100);

$results = [];

if ($keyword !== '') {

    // Cari nama file di seluruh bucket
    $stmt = $pdo->prepare("
        SELECT
            f.id,
            f.bucket_id,
            f.folder_id,
            f.original_name,
            f.file_type,
            f.file_size,
            f.uploaded_at,

            b.name AS bucket_name,
            sf.name AS folder_name

        FROM storage_files f

        INNER JOIN buckets b
            ON b.id = f.bucket_id

        LEFT JOIN storage_folders sf
            ON sf.id = f.folder_id
            AND sf.bucket_id = f.bucket_id

        WHERE f.original_name LIKE :keyword

        ORDER BY f.uploaded_at DESC

        LIMIT 100
    ");

    $stmt->execute([
        'keyword' => '%' . $keyword . '%'
    ]);

    $results = $stmt->fetchAll();
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pencarian Dokumen | Bucket Storage</title>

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

        <p class="menu-title">NAVIGASI</p>

        <div class="bucket-menu">

            <a href="index.php">
                <span class="menu-icon">▦</span>
                <span class="menu-name">Dashboard</span>
            </a>

            <a href="search.php" class="active">
                <span class="menu-icon">⌕</span>
                <span class="menu-name">Pencarian File</span>
            </a>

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
                    Workspace / Search
                </span>

                <h1>Pencarian Dokumen</h1>
            </div>

            <a href="index.php" class="back-dashboard">
                ← Dashboard
            </a>

        </header>


        <!-- SEARCH AREA -->
        <section class="search-banner">

            <span class="eyebrow">DOCUMENT SEARCH ENGINE</span>

            <h2>Temukan dokumen dengan mudah.</h2>

            <p>
                Cari dokumen akademik dari seluruh bucket
                penyimpanan dalam satu tempat.
            </p>

            <form
                method="GET"
                action="search.php"
                class="search-form"
            >

                <div class="search-input-wrapper">

                    <span>⌕</span>

                    <input
                        type="search"
                        name="q"
                        placeholder="Masukkan nama dokumen..."
                        value="<?= e($keyword) ?>"
                        maxlength="100"
                        required
                    >

                </div>

                <button type="submit" class="btn-primary">
                    Cari Dokumen
                </button>

            </form>

        </section>


        <!-- RESULTS -->
        <section class="search-results-section">

            <div class="section-heading">

                <div>

                    <span class="eyebrow">SEARCH RESULTS</span>

                    <h2>
                        <?= $keyword !== ''
                            ? 'Hasil Pencarian'
                            : 'Dokumen Tersimpan' ?>
                    </h2>

                </div>

                <?php if ($keyword !== ''): ?>

                    <span class="bucket-total">
                        <?= count($results) ?> hasil
                    </span>

                <?php endif; ?>

            </div>


            <?php if ($keyword === ''): ?>

                <div class="folder-empty">

                    <div class="empty-folder-icon">⌕</div>

                    <h3>Mulai pencarian dokumen</h3>

                    <p>
                        Ketik nama file yang ingin kamu temukan
                        pada kolom pencarian.
                    </p>

                </div>


            <?php elseif (!empty($results)): ?>

                <div class="stored-file-list">

                    <?php foreach ($results as $file): ?>

                        <?php

                        $locationUrl = 'bucket.php?id='
                            . (int) $file['bucket_id'];

                        if ($file['folder_id'] !== null) {
                            $locationUrl .= '&folder='
                                . (int) $file['folder_id'];
                        }

                        ?>

                        <div class="stored-file-row">

                            <div class="stored-file-info">

                                <div class="stored-file-icon">
                                    <?= e(strtoupper(pathinfo(
                                        $file['original_name'],
                                        PATHINFO_EXTENSION
                                    ))) ?>
                                </div>

                                <div class="stored-file-details">

                                    <strong>
                                        <?= e($file['original_name']) ?>
                                    </strong>

                                    <span>
                                        <?= e($file['bucket_name']) ?>
                                    </span>

                                    <small>
                                        <?= $file['folder_name']
                                            ? 'Folder: ' . e($file['folder_name'])
                                            : 'Folder utama' ?>
                                        ·
                                        <?= formatFileSize(
                                            (int) $file['file_size']
                                        ) ?>
                                    </small>

                                </div>

                            </div>


                            <div class="stored-file-actions">

                                <a
                                    href="<?= e($locationUrl) ?>"
                                    class="btn-location"
                                >
                                    Lokasi
                                </a>

                                <a
                                    href="file_action.php?action=download&id=<?= (int) $file['id'] ?>"
                                    class="btn-download"
                                >
                                    Download
                                </a>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

                <?php if (count($results) >= 100): ?>

                    <p class="search-note">
                        Maksimal 100 hasil ditampilkan.
                        Perjelas kata kunci untuk hasil lebih spesifik.
                    </p>

                <?php endif; ?>


            <?php else: ?>

                <div class="folder-empty">

                    <div class="empty-folder-icon">📄</div>

                    <h3>Dokumen tidak ditemukan</h3>

                    <p>
                        Tidak ada file dengan nama
                        "<?= e($keyword) ?>".
                        Coba gunakan kata kunci lainnya.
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

</body>
</html>
