<?php
/**
 * Data Kelas
 * Sistem Keuangan TPQ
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
        $id = filter_var($_POST['id_kelas'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            setFlash('danger', 'Data kelas tidak valid!');
        } else {
            $check_stmt = mysqli_prepare($conn, 'SELECT COUNT(*) FROM santri WHERE id_kelas = ?');
            mysqli_stmt_bind_param($check_stmt, 'i', $id);
            mysqli_stmt_execute($check_stmt);
            mysqli_stmt_bind_result($check_stmt, $total_santri);
            mysqli_stmt_fetch($check_stmt);
            mysqli_stmt_close($check_stmt);

            if ($total_santri > 0) {
                setFlash('danger', 'Kelas tidak dapat dihapus karena masih memiliki data santri!');
            } else {
                $delete_stmt = mysqli_prepare($conn, 'DELETE FROM kelas WHERE id_kelas = ?');
                mysqli_stmt_bind_param($delete_stmt, 'i', $id);
                $deleted = mysqli_stmt_execute($delete_stmt) && mysqli_stmt_affected_rows($delete_stmt) === 1;
                mysqli_stmt_close($delete_stmt);
                if ($deleted) {
                    logActivity('Menghapus data kelas', 'kelas', $id);
                    setFlash('success', 'Data kelas berhasil dihapus!');
                } else {
                    setFlash('danger', 'Data kelas tidak ditemukan atau gagal dihapus!');
                }
            }
        }
    } else {
        $id_kelas = filter_var($_POST['id_kelas'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $nama_kelas = trim((string)($_POST['nama_kelas'] ?? ''));

        if ($nama_kelas === '') {
            setFlash('danger', 'Nama kelas harus diisi!');
        } elseif (mb_strlen($nama_kelas) > 20) {
            setFlash('danger', 'Nama kelas maksimal 20 karakter!');
        } else {
            $duplicate_stmt = mysqli_prepare($conn, 'SELECT id_kelas FROM kelas WHERE nama_kelas = ? AND id_kelas <> ? LIMIT 1');
            mysqli_stmt_bind_param($duplicate_stmt, 'si', $nama_kelas, $id_kelas);
            mysqli_stmt_execute($duplicate_stmt);
            mysqli_stmt_store_result($duplicate_stmt);
            $is_duplicate = mysqli_stmt_num_rows($duplicate_stmt) > 0;
            mysqli_stmt_close($duplicate_stmt);

            if ($is_duplicate) {
                setFlash('danger', 'Nama kelas sudah digunakan!');
            } elseif ($id_kelas === 0) {
                $save_stmt = mysqli_prepare($conn, 'INSERT INTO kelas (nama_kelas) VALUES (?)');
                mysqli_stmt_bind_param($save_stmt, 's', $nama_kelas);
                if (mysqli_stmt_execute($save_stmt)) {
                    $saved_id = mysqli_insert_id($conn);
                    logActivity('Menambah data kelas', 'kelas', $saved_id);
                    setFlash('success', 'Data kelas berhasil ditambahkan!');
                } else {
                    setFlash('danger', 'Gagal menyimpan data kelas!');
                }
                mysqli_stmt_close($save_stmt);
            } else {
                $save_stmt = mysqli_prepare($conn, 'UPDATE kelas SET nama_kelas = ? WHERE id_kelas = ?');
                mysqli_stmt_bind_param($save_stmt, 'si', $nama_kelas, $id_kelas);
                $saved = mysqli_stmt_execute($save_stmt);
                $exists = mysqli_stmt_affected_rows($save_stmt) > 0;
                mysqli_stmt_close($save_stmt);

                if ($saved) {
                    // A zero affected-row count is also valid when the submitted name is unchanged.
                    $exists_stmt = mysqli_prepare($conn, 'SELECT 1 FROM kelas WHERE id_kelas = ?');
                    mysqli_stmt_bind_param($exists_stmt, 'i', $id_kelas);
                    mysqli_stmt_execute($exists_stmt);
                    mysqli_stmt_store_result($exists_stmt);
                    $exists = $exists || mysqli_stmt_num_rows($exists_stmt) === 1;
                    mysqli_stmt_close($exists_stmt);
                }

                if ($saved && $exists) {
                    logActivity('Mengubah data kelas', 'kelas', $id_kelas);
                    setFlash('success', 'Data kelas berhasil diubah!');
                } else {
                    setFlash('danger', 'Data kelas tidak ditemukan atau gagal diubah!');
                }
            }
        }
    }

    header('Location: index.php');
    exit;
}

// NOW include header/sidebar - AFTER redirect logic
$page_title = 'Data Kelas';
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
require_once '../../includes/topbar.php';

// Get data
$query = "SELECT k.*, COUNT(s.id_santri) as jumlah_santri
          FROM kelas k
          LEFT JOIN santri s ON k.id_kelas = s.id_kelas
          GROUP BY k.id_kelas
          ORDER BY k.nama_kelas";
$result = mysqli_query($conn, $query);
?>

<!-- Page Header (SB Admin Pro style) -->
<header class="page-header page-header-compact page-header-light border-bottom bg-white mb-4">
    <div class="container-xl px-4">
        <div class="page-header-content">
            <div class="row align-items-center justify-content-between pt-3">
                <div class="col-auto mb-3">
                    <h1 class="page-header-title">
                        <div class="page-header-icon"><i class="fas fa-chalkboard"></i></div>
                        Data Kelas
                    </h1>
                </div>
                <div class="col-12 col-md-auto mb-3">
                    <a href="<?php echo $base_url; ?>/pages/santri/pindahkelas.php" class="btn btn-outline-primary me-2">
                        <i class="fas fa-exchange-alt me-1"></i> Pindah Kelas Santri
                    </a>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#kelasModal"
                        onclick="resetForm()">
                        <i class="fas fa-plus me-1"></i> Tambah Kelas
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
            <h6 class="m-0 font-weight-bold text-primary">Daftar Kelas</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" id="dataTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Kelas</th>
                            <th>Jumlah Santri</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1;
                        while ($row = mysqli_fetch_assoc($result)): ?>
                            <tr>
                                <td><?php echo $no++; ?></td>
                                <td><?php echo htmlspecialchars($row['nama_kelas']); ?></td>
                                <td class="text-center">
                                    <span class="badge bg-info text-dark"><?php echo $row['jumlah_santri']; ?></span>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex justify-content-center align-items-center">
                                        <div class="dropdown no-caret me-2">
                                            <button class="btn btn-datatable btn-icon btn-transparent-dark dropdown-toggle" id="dropdownMenuLink_<?php echo $row['id_kelas']; ?>" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <div class="dropdown-menu dropdown-menu-right shadow animated--fade-in" aria-labelledby="dropdownMenuLink_<?php echo $row['id_kelas']; ?>">
                                                <div class="dropdown-header">Aksi:</div>
                                                <a class="dropdown-item" href="javascript:void(0)" onclick='editKelas(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, "UTF-8"); ?>)'>
                                                    <i class="fas fa-edit fa-sm fa-fw mr-2 text-gray-400"></i> Edit
                                                </a>
                                            </div>
                                        </div>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus kelas ini?')">
                                            <?php echo csrfField(); ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id_kelas" value="<?php echo (int)$row['id_kelas']; ?>">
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
<div class="modal fade" id="kelasModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Tambah Kelas</h5>
                <button class="close" type="button" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="save">
                <div class="modal-body">
                    <input type="hidden" name="id_kelas" id="id_kelas">
                    <div class="form-group">
                        <label>Nama Kelas <span class="text-danger">*</span></label>
                        <input type="text" name="nama_kelas" id="nama_kelas" class="form-control" maxlength="20" required>
                        <small class="text-muted">Contoh: X RPL 1, XI TKJ 2</small>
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
    document.getElementById("modalTitle").textContent = "Tambah Kelas";
    document.getElementById("id_kelas").value = "";
    document.getElementById("nama_kelas").value = "";
}

function editKelas(data) {
    document.getElementById("modalTitle").textContent = "Edit Kelas";
    document.getElementById("id_kelas").value = data.id_kelas;
    document.getElementById("nama_kelas").value = data.nama_kelas;
    $("#kelasModal").modal("show");
}
</script>
';

require_once '../../includes/footer.php';
?>
