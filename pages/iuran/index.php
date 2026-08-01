<?php
/**
 * Data Kategori Iuran
 * Sistem Administrasi Keuangan Sekolah
 */

// Start session and require config FIRST
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../../config/app.php';
require_once '../../config/database.php';

// Handle every mutation before any HTML output.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        header('Location: index.php');
        exit;
    }

    $action = $_POST['action'] ?? 'save';
    if ($action === 'delete') {
        $id = filter_var($_POST['id_iuran'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            setFlash('danger', 'Data iuran tidak valid!');
        } else {
            $usage_stmt = mysqli_prepare($conn, '
                SELECT
                    (SELECT COUNT(*) FROM santri WHERE id_iuran = ?) +
                    (SELECT COUNT(*) FROM santri_iuran WHERE id_iuran = ?) +
                    (SELECT COUNT(*) FROM pembayaran WHERE id_iuran = ?) AS total
            ');
            mysqli_stmt_bind_param($usage_stmt, 'iii', $id, $id, $id);
            mysqli_stmt_execute($usage_stmt);
            mysqli_stmt_bind_result($usage_stmt, $usage_count);
            mysqli_stmt_fetch($usage_stmt);
            mysqli_stmt_close($usage_stmt);

            if ($usage_count > 0) {
                setFlash('danger', 'Kategori iuran tidak dapat dihapus karena masih digunakan atau memiliki riwayat pembayaran!');
            } else {
                $delete_stmt = mysqli_prepare($conn, 'DELETE FROM iuran WHERE id_iuran = ?');
                mysqli_stmt_bind_param($delete_stmt, 'i', $id);
                $deleted = mysqli_stmt_execute($delete_stmt) && mysqli_stmt_affected_rows($delete_stmt) === 1;
                mysqli_stmt_close($delete_stmt);
                if ($deleted) {
                    logActivity('Menghapus kategori iuran', 'iuran', $id);
                    setFlash('success', 'Kategori iuran berhasil dihapus!');
                } else {
                    setFlash('danger', 'Data iuran tidak ditemukan atau gagal dihapus!');
                }
            }
        }
    } else {
        $id_iuran = filter_var($_POST['id_iuran'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $nama_iuran = trim((string)($_POST['nama_iuran'] ?? ''));
        $tahun = filter_var($_POST['tahun'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2020, 'max_range' => 2050]]);
        $periode_tipe = (string)($_POST['periode_tipe'] ?? '');
        $nominal_raw = preg_replace('/[^0-9]/', '', (string)($_POST['nominal'] ?? ''));
        $nominal = $nominal_raw === '' ? 0 : (float)$nominal_raw;
        $keterangan = trim((string)($_POST['keterangan'] ?? ''));

        $error = '';
        if ($nama_iuran === '' || mb_strlen($nama_iuran) > 100) {
            $error = 'Nama iuran harus diisi dan maksimal 100 karakter!';
        } elseif (!$tahun) {
            $error = 'Tahun iuran harus berada antara 2020 dan 2050!';
        } elseif (!in_array($periode_tipe, ['bulanan', 'tahunan'], true)) {
            $error = 'Tipe periode iuran tidak valid!';
        } elseif ($nominal <= 0 || $nominal > 9999999999999.99) {
            $error = 'Nominal iuran harus lebih dari nol dan berada dalam batas yang diizinkan!';
        } elseif (mb_strlen($keterangan) > 255) {
            $error = 'Keterangan maksimal 255 karakter!';
        }

        if ($error === '') {
            $duplicate_stmt = mysqli_prepare($conn, 'SELECT id_iuran FROM iuran WHERE nama_iuran = ? AND tahun = ? AND periode_tipe = ? AND id_iuran <> ? LIMIT 1');
            mysqli_stmt_bind_param($duplicate_stmt, 'sisi', $nama_iuran, $tahun, $periode_tipe, $id_iuran);
            mysqli_stmt_execute($duplicate_stmt);
            mysqli_stmt_store_result($duplicate_stmt);
            $is_duplicate = mysqli_stmt_num_rows($duplicate_stmt) > 0;
            mysqli_stmt_close($duplicate_stmt);
            if ($is_duplicate) {
                $error = 'Kategori iuran dengan nama, tahun, dan periode tersebut sudah ada!';
            }
        }

        if ($error !== '') {
            setFlash('danger', $error);
        } elseif ($id_iuran === 0) {
            $save_stmt = mysqli_prepare($conn, 'INSERT INTO iuran (nama_iuran, tahun, periode_tipe, nominal, keterangan) VALUES (?, ?, ?, ?, ?)');
            mysqli_stmt_bind_param($save_stmt, 'sisds', $nama_iuran, $tahun, $periode_tipe, $nominal, $keterangan);
            if (mysqli_stmt_execute($save_stmt)) {
                $saved_id = mysqli_insert_id($conn);
                logActivity('Menambah kategori iuran', 'iuran', $saved_id);
                setFlash('success', 'Kategori iuran berhasil ditambahkan!');
            } else {
                setFlash('danger', 'Gagal menyimpan kategori iuran!');
            }
            mysqli_stmt_close($save_stmt);
        } else {
            $save_stmt = mysqli_prepare($conn, 'UPDATE iuran SET nama_iuran = ?, tahun = ?, periode_tipe = ?, nominal = ?, keterangan = ? WHERE id_iuran = ?');
            mysqli_stmt_bind_param($save_stmt, 'sisdsi', $nama_iuran, $tahun, $periode_tipe, $nominal, $keterangan, $id_iuran);
            $saved = mysqli_stmt_execute($save_stmt);
            mysqli_stmt_close($save_stmt);
            if ($saved) {
                logActivity('Mengubah kategori iuran', 'iuran', $id_iuran);
                setFlash('success', 'Kategori iuran berhasil diubah!');
            } else {
                setFlash('danger', 'Data iuran tidak ditemukan atau gagal diubah!');
            }
        }
    }

    header('Location: index.php');
    exit;
}

// NOW include header/sidebar - AFTER redirect logic
$page_title = 'Kategori Iuran';
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
require_once '../../includes/topbar.php';

// Get data
$query = "SELECT b.*, COUNT(s.id_santri) as jumlah_santri 
          FROM iuran b 
          LEFT JOIN santri s ON b.id_iuran = s.id_iuran 
          GROUP BY b.id_iuran 
          ORDER BY b.nama_iuran ASC, b.tahun DESC";
$result = mysqli_query($conn, $query);
?>

<!-- Page Header (SB Admin Pro style) -->
<header class="page-header page-header-compact page-header-light border-bottom bg-white mb-4">
    <div class="container-xl px-4">
        <div class="page-header-content">
            <div class="row align-items-center justify-content-between pt-3">
                <div class="col-auto mb-3">
                    <h1 class="page-header-title">
                        <div class="page-header-icon"><i class="fas fa-tags"></i></div>
                        Kategori Iuran
                    </h1>
                </div>
                <div class="col-12 col-md-auto mb-3">
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#iuranModal"
                        onclick="resetForm()">
                        <i class="fas fa-plus me-1"></i> Tambah Kategori
                    </button>
                </div>
            </div>
        </div>
    </div>
</header>

<!-- Begin Page Content -->
<div class="container-xl px-4 mt-4">

    <!-- DataTales -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Daftar Kategori Iuran (Tagihan)</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" id="dataTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Iuran</th>
                            <th>Tipe Periode</th>
                            <th>Tahun/Periode</th>
                            <th>Nominal</th>
                            <th>Keterangan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1;
                        while ($row = mysqli_fetch_assoc($result)): ?>
                            <tr>
                                <td><?php echo $no++; ?></td>
                                <td class="font-weight-bold"><?php echo htmlspecialchars($row['nama_iuran']); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo ($row['periode_tipe'] ?? 'bulanan') == 'tahunan' ? 'warning' : 'primary'; ?>">
                                        <?php echo ucfirst($row['periode_tipe'] ?? 'bulanan'); ?>
                                    </span>
                                </td>
                                <td><span class="badge bg-primary text-white"><?php echo $row['tahun']; ?></span></td>
                                <td class="font-weight-bold text-success"><?php echo formatRupiah($row['nominal']); ?></td>
                                <td><?php echo htmlspecialchars($row['keterangan']); ?></td>
                               
                                <td class="text-center">
                                    <div class="d-flex justify-content-center align-items-center">
                                        <div class="dropdown no-caret me-2">
                                            <button class="btn btn-datatable btn-icon btn-transparent-dark dropdown-toggle" id="dropdownMenuLink_<?php echo $row['id_iuran']; ?>" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <div class="dropdown-menu dropdown-menu-right shadow animated--fade-in" aria-labelledby="dropdownMenuLink_<?php echo $row['id_iuran']; ?>">
                                                <div class="dropdown-header">Aksi:</div>
                                                <a class="dropdown-item" href="javascript:void(0)" onclick='editIuran(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, "UTF-8"); ?>)'>
                                                    <i class="fas fa-edit fa-sm fa-fw mr-2 text-gray-400"></i> Edit
                                                </a>
                                            </div>
                                        </div>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus kategori iuran ini?')">
                                            <?php echo csrfField(); ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id_iuran" value="<?php echo (int)$row['id_iuran']; ?>">
                                            <button type="submit" class="btn btn-datatable btn-icon btn-transparent-dark">
                                                <i class="far fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
<!-- /.container-xl -->

<!-- Modal -->
<div class="modal fade" id="iuranModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Tambah Kategori Iuran</h5>
                <button class="close" type="button" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="save">
                <div class="modal-body">
                    <input type="hidden" name="id_iuran" id="id_iuran">
                    <div class="form-group">
                        <label>Nama Iuran <span class="text-danger">*</span></label>
                        <input type="text" name="nama_iuran" id="nama_iuran" class="form-control" maxlength="100"
                            placeholder="Contoh: SPP Bulanan, Uang Seragam, dll" required>
                    </div>
                    <div class="form-group">
                        <label>Tahun/Periode</label>
                        <input type="number" name="tahun" id="tahun" class="form-control" min="2020" max="2050"
                            value="<?php echo date('Y'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Tipe Periode <span class="text-danger">*</span></label>
                        <select name="periode_tipe" id="periode_tipe" class="form-control" required>
                            <option value="bulanan">Bulanan</option>
                            <option value="tahunan">Tahunan</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Nominal <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <div class="input-group-prepend">
                                <span class="input-group-text">Rp</span>
                            </div>
                            <input type="text" name="nominal" id="nominal" class="form-control"
                                onkeyup="formatCurrency(this)" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Keterangan</label>
                        <textarea name="keterangan" id="keterangan" class="form-control" maxlength="255" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$extra_js = '
<script>
function resetForm() {
    document.getElementById("modalTitle").textContent = "Tambah Kategori Iuran";
    document.getElementById("id_iuran").value = "";
    document.getElementById("nama_iuran").value = "";
    document.getElementById("tahun").value = new Date().getFullYear();
    document.getElementById("periode_tipe").value = "bulanan";
    document.getElementById("nominal").value = "";
    document.getElementById("keterangan").value = "";
}

function editIuran(data) {
    document.getElementById("modalTitle").textContent = "Edit Kategori Iuran";
    document.getElementById("id_iuran").value = data.id_iuran;
    document.getElementById("nama_iuran").value = data.nama_iuran;
    document.getElementById("tahun").value = data.tahun;
    document.getElementById("periode_tipe").value = data.periode_tipe || "bulanan";
    document.getElementById("nominal").value = new Intl.NumberFormat("id-ID").format(data.nominal);
    document.getElementById("keterangan").value = data.keterangan || "";
    $("#iuranModal").modal("show");
}
</script>
';

require_once '../../includes/footer.php';
?>



