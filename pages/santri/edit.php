<?php
/**
 * Edit Santri
 * Sistem Keuangan TPQ
 */

// Start output buffering to prevent header errors
ob_start();

$page_title = 'Edit Santri';
require_once '../../includes/header.php';

// Check ID
if (!isset($_GET['id'])) {
    setFlash('danger', 'ID Santri tidak ditemukan!');
    header("Location: index.php");
    exit;
}

$id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;

// Get student data
$get_stmt = mysqli_prepare($conn, 'SELECT * FROM santri WHERE id_santri = ?');
mysqli_stmt_bind_param($get_stmt, 'i', $id);
mysqli_stmt_execute($get_stmt);
$result = mysqli_stmt_get_result($get_stmt);
$data = mysqli_fetch_assoc($result);
mysqli_stmt_close($get_stmt);

if (!$data) {
    setFlash('danger', 'Data santri tidak ditemukan!');
    header("Location: index.php");
    exit;
}

$errors = [];
$selected_iuran = [];
$iuran_rel = mysqli_query($conn, "SELECT id_iuran FROM santri_iuran WHERE id_santri = '$id' AND is_active = 1");
while ($br = mysqli_fetch_assoc($iuran_rel)) {
    $selected_iuran[] = (string)$br['id_iuran'];
}
if (empty($selected_iuran) && !empty($data['id_iuran'])) {
    $selected_iuran[] = (string)$data['id_iuran'];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        header('Location: edit.php?id=' . $id);
        exit;
    }

    $nama = trim((string)($_POST['nama'] ?? ''));
    $tempat_lahir = trim((string)($_POST['tempat_lahir'] ?? ''));
    $tanggal_lahir = trim((string)($_POST['tanggal_lahir'] ?? ''));
    $id_kelas = filter_var($_POST['id_kelas'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $alamat = trim((string)($_POST['alamat'] ?? ''));
    $status = (string)($_POST['status'] ?? '');
    $id_iuran_list = is_array($_POST['id_iuran'] ?? null) ? $_POST['id_iuran'] : [];
    $id_iuran_clean = array_values(array_unique(array_filter(array_map('intval', $id_iuran_list), static function ($value) { return $value > 0; })));
    $selected_iuran = array_map('strval', $id_iuran_clean);

    $data = array_merge($data, compact('nama', 'tempat_lahir', 'tanggal_lahir', 'id_kelas', 'alamat', 'status'));
    if ($nama === '' || mb_strlen($nama) > 100) $errors[] = 'Nama harus diisi dan maksimal 100 karakter!';
    if (mb_strlen($tempat_lahir) > 100) $errors[] = 'Tempat lahir maksimal 100 karakter!';
    if (!validDate($tanggal_lahir) || ($tanggal_lahir !== '' && $tanggal_lahir > date('Y-m-d'))) $errors[] = 'Tanggal lahir tidak valid atau berada di masa depan!';
    if ($id_kelas === 0) $errors[] = 'Kelas harus dipilih!';
    if (empty($id_iuran_clean)) $errors[] = 'Kategori iuran harus dipilih!';
    if (!in_array($status, ['active', 'lulus'], true)) $errors[] = 'Status santri tidak valid!';

    if (empty($errors)) {
        $kelas_stmt = mysqli_prepare($conn, 'SELECT 1 FROM kelas WHERE id_kelas = ?');
        mysqli_stmt_bind_param($kelas_stmt, 'i', $id_kelas);
        mysqli_stmt_execute($kelas_stmt);
        mysqli_stmt_store_result($kelas_stmt);
        if (mysqli_stmt_num_rows($kelas_stmt) !== 1) $errors[] = 'Kelas yang dipilih tidak ditemukan!';
        mysqli_stmt_close($kelas_stmt);
        $id_list = implode(',', $id_iuran_clean);
        $valid_count = (int)(mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM iuran WHERE id_iuran IN ($id_list)"))[0] ?? 0);
        if ($valid_count !== count($id_iuran_clean)) $errors[] = 'Salah satu kategori iuran tidak valid!';
    }

    if (empty($errors)) {
        mysqli_begin_transaction($conn);
        try {
            $id_iuran_utama = $id_iuran_clean[0];
            $save_stmt = mysqli_prepare($conn, 'UPDATE santri SET nama = ?, tempat_lahir = NULLIF(?, ""), tanggal_lahir = NULLIF(?, ""), id_kelas = ?, alamat = NULLIF(?, ""), id_iuran = ?, status = ? WHERE id_santri = ?');
            mysqli_stmt_bind_param($save_stmt, 'sssisisi', $nama, $tempat_lahir, $tanggal_lahir, $id_kelas, $alamat, $id_iuran_utama, $status, $id);
            if (!mysqli_stmt_execute($save_stmt)) throw new RuntimeException(mysqli_stmt_error($save_stmt));
            mysqli_stmt_close($save_stmt);

            $disable_stmt = mysqli_prepare($conn, 'UPDATE santri_iuran SET is_active = 0 WHERE id_santri = ?');
            mysqli_stmt_bind_param($disable_stmt, 'i', $id);
            if (!mysqli_stmt_execute($disable_stmt)) throw new RuntimeException(mysqli_stmt_error($disable_stmt));
            mysqli_stmt_close($disable_stmt);

            $relation_stmt = mysqli_prepare($conn, 'INSERT INTO santri_iuran (id_santri, id_iuran, is_active) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE is_active = 1');
            foreach ($id_iuran_clean as $id_iuran_item) {
                mysqli_stmt_bind_param($relation_stmt, 'ii', $id, $id_iuran_item);
                if (!mysqli_stmt_execute($relation_stmt)) throw new RuntimeException(mysqli_stmt_error($relation_stmt));
            }
            mysqli_stmt_close($relation_stmt);
            mysqli_commit($conn);
            logActivity('Mengubah data santri', 'santri', $id);
            setFlash('success', 'Data santri berhasil diperbarui!');
            ob_end_clean();
            header('Location: index.php');
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            error_log('Gagal mengubah santri: ' . $e->getMessage());
            $errors[] = 'Gagal memperbarui data santri. Silakan coba lagi.';
        }
    }
}

// Get kelas
$kelas_list = mysqli_query($conn, "SELECT * FROM kelas ORDER BY nama_kelas");

// Get Iuran grouped by period type
$iuran_result = mysqli_query($conn, "SELECT * FROM iuran ORDER BY periode_tipe ASC, nama_iuran ASC, tahun DESC");
$iuran_grouped = [
    'bulanan' => [],
    'tahunan' => [],
    'lainnya' => []
];
while ($iuran_result && ($iuran = mysqli_fetch_assoc($iuran_result))) {
    $type = $iuran['periode_tipe'] ?? 'lainnya';
    if (!isset($iuran_grouped[$type])) {
        $type = 'lainnya';
    }
    $iuran_grouped[$type][] = $iuran;
}

require_once '../../includes/sidebar.php';
require_once '../../includes/topbar.php';
?>

<!-- Page Header (SB Admin Pro style) -->
<header class="page-header page-header-compact page-header-light border-bottom bg-white mb-4">
    <div class="container-xl px-4">
        <div class="page-header-content">
            <div class="row align-items-center justify-content-between pt-3">
                <div class="col-auto mb-3">
                    <h1 class="page-header-title">
                        <div class="page-header-icon"><i class="fas fa-user-edit"></i></div>
                        Edit Santri
                    </h1>
                </div>
                <div class="col-12 col-md-auto mb-3">
                    <a href="index.php" class="btn btn-sm btn-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Kembali
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>

<!-- Begin Page Content -->
<div class="container-xl px-4 mt-4">

    <?php if (!empty($errors)): ?>
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Terjadi Kesalahan!',
                text: <?php echo json_encode(implode("\n", $errors), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                showConfirmButton: true
            });
        </script>
    <?php endif; ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Form Edit Santri</h6>
        </div>
        <div class="card-body">
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" name="nama" class="form-control" maxlength="100"
                                value="<?php echo htmlspecialchars($data['nama']); ?>" required>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Tempat Lahir</label>
                                    <input type="text" name="tempat_lahir" class="form-control" maxlength="100"
                                        value="<?php echo htmlspecialchars($data['tempat_lahir']); ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Tanggal Lahir</label>
                                    <input type="date" name="tanggal_lahir" class="form-control" max="<?php echo date('Y-m-d'); ?>"
                                        value="<?php echo $data['tanggal_lahir']; ?>">
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Status Santri <span class="text-danger">*</span></label>
                            <select name="status" class="form-control" required>
                                <option value="active" <?php echo $data['status'] == 'active' ? 'selected' : ''; ?>>Aktif</option>
                                <option value="lulus" <?php echo $data['status'] == 'lulus' ? 'selected' : ''; ?>>Lulus</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Kelas <span class="text-danger">*</span></label>
                            <select name="id_kelas" class="form-control" required>
                                <?php while ($kelas = mysqli_fetch_assoc($kelas_list)): ?>
                                    <option value="<?php echo $kelas['id_kelas']; ?>" <?php echo $data['id_kelas'] == $kelas['id_kelas'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($kelas['nama_kelas']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Kategori Iuran (Tagihan) <span class="text-danger">*</span></label>
                            <div class="border rounded p-3" style="max-height: 280px; overflow-y: auto;">
                                <?php foreach (['bulanan' => 'Tagihan Bulanan', 'tahunan' => 'Tagihan Tahunan', 'lainnya' => 'Lainnya'] as $key => $label): ?>
                                    <?php if (!empty($iuran_grouped[$key])): ?>
                                        <div class="font-weight-bold text-primary mb-2"><?php echo $label; ?></div>
                                        <?php foreach ($iuran_grouped[$key] as $iuran): ?>
                                            <div class="custom-control custom-checkbox mb-2 ml-1">
                                                <input
                                                    type="checkbox"
                                                    class="custom-control-input"
                                                    id="edit_iuran_<?php echo (int)$iuran['id_iuran']; ?>"
                                                    name="id_iuran[]"
                                                    value="<?php echo (int)$iuran['id_iuran']; ?>"
                                                    <?php echo in_array((string)$iuran['id_iuran'], $selected_iuran, true) ? 'checked' : ''; ?>>
                                                <label class="custom-control-label" for="edit_iuran_<?php echo (int)$iuran['id_iuran']; ?>">
                                                    <?php echo htmlspecialchars($iuran['nama_iuran']); ?> (<?php echo $iuran['tahun']; ?>) - <?php echo formatRupiah($iuran['nominal']); ?>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                        <hr class="my-2">
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                            <small class="text-muted">Centang satu atau lebih kategori iuran.</small>
                        </div>
                        <div class="form-group">
                            <label>Alamat</label>
                            <textarea name="alamat" class="form-control"
                                rows="3"><?php echo htmlspecialchars($data['alamat']); ?></textarea>
                        </div>
                    </div>
                </div>
                <hr>
                <div class="text-right">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="fas fa-save mr-2"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
<!-- /.container-fluid -->

<?php require_once '../../includes/footer.php'; ?>
