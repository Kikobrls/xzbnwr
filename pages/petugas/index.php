<?php
ob_start();
/**
 * Data Petugas
 * Sistem Keuangan TPQ
 */

require_once '../../config/app.php';
require_once '../../config/database.php';

if (($_SESSION['level'] ?? '') !== 'admin') {
    setFlash('danger', 'Anda tidak memiliki akses ke halaman ini!');
    header('Location: ' . baseUrl('index.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        header('Location: index.php');
        exit;
    }

    $action = $_POST['action'] ?? 'save';
    $current_user_id = (int)($_SESSION['id_petugas'] ?? 0);

    if ($action === 'delete') {
        $id = filter_var($_POST['id_petugas'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            setFlash('danger', 'Data petugas tidak valid!');
        } elseif ($id === $current_user_id) {
            setFlash('danger', 'Anda tidak dapat menghapus akun sendiri!');
        } else {
            $target_stmt = mysqli_prepare($conn, 'SELECT level, status, (SELECT COUNT(*) FROM pembayaran WHERE id_petugas = ?) FROM petugas WHERE id_petugas = ?');
            mysqli_stmt_bind_param($target_stmt, 'ii', $id, $id);
            mysqli_stmt_execute($target_stmt);
            mysqli_stmt_bind_result($target_stmt, $target_level, $target_status, $payment_count);
            $target_exists = mysqli_stmt_fetch($target_stmt);
            mysqli_stmt_close($target_stmt);

            $active_admin_count = (int)(mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM petugas WHERE level = 'admin' AND status = 'active'"))[0] ?? 0);
            if (!$target_exists) {
                setFlash('danger', 'Data petugas tidak ditemukan!');
            } elseif ($target_level === 'admin' && $target_status === 'active' && $active_admin_count <= 1) {
                setFlash('danger', 'Admin aktif terakhir tidak dapat dihapus atau dinonaktifkan!');
            } elseif ($payment_count > 0) {
                $inactive_stmt = mysqli_prepare($conn, "UPDATE petugas SET status = 'inactive' WHERE id_petugas = ?");
                mysqli_stmt_bind_param($inactive_stmt, 'i', $id);
                $ok = mysqli_stmt_execute($inactive_stmt);
                mysqli_stmt_close($inactive_stmt);
                if ($ok) {
                    logActivity('Menonaktifkan akun petugas', 'petugas', $id);
                    setFlash('warning', 'Petugas memiliki riwayat pembayaran sehingga akun dinonaktifkan, bukan dihapus.');
                } else {
                    setFlash('danger', 'Gagal menonaktifkan akun petugas!');
                }
            } else {
                $delete_stmt = mysqli_prepare($conn, 'DELETE FROM petugas WHERE id_petugas = ?');
                mysqli_stmt_bind_param($delete_stmt, 'i', $id);
                $deleted = mysqli_stmt_execute($delete_stmt) && mysqli_stmt_affected_rows($delete_stmt) === 1;
                mysqli_stmt_close($delete_stmt);
                if ($deleted) {
                    logActivity('Menghapus data petugas', 'petugas', $id);
                    setFlash('success', 'Data petugas berhasil dihapus!');
                } else {
                    setFlash('danger', 'Gagal menghapus data petugas!');
                }
            }
        }
    } else {
        $id_petugas = filter_var($_POST['id_petugas'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
        $username = trim((string)($_POST['username'] ?? ''));
        $nama_petugas = trim((string)($_POST['nama_petugas'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $no_telp = trim((string)($_POST['no_telp'] ?? ''));
        $level = (string)($_POST['level'] ?? '');
        $status = (string)($_POST['status'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $error = '';

        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            $error = 'Username harus 3-50 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda minus!';
        } elseif ($nama_petugas === '' || mb_strlen($nama_petugas) > 100) {
            $error = 'Nama petugas harus diisi dan maksimal 100 karakter!';
        } elseif ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100)) {
            $error = 'Alamat email tidak valid!';
        } elseif ($no_telp !== '' && (!preg_match('/^[0-9+() -]{6,15}$/', $no_telp))) {
            $error = 'Nomor telepon tidak valid atau lebih dari 15 karakter!';
        } elseif (!in_array($level, ['admin', 'petugas'], true) || !in_array($status, ['active', 'inactive'], true)) {
            $error = 'Level atau status petugas tidak valid!';
        } elseif ($id_petugas === 0 && strlen($password) < 6) {
            $error = 'Password petugas baru minimal 6 karakter!';
        } elseif ($password !== '' && strlen($password) < 6) {
            $error = 'Password minimal 6 karakter!';
        }

        $existing = null;
        if ($error === '' && $id_petugas > 0) {
            $existing_stmt = mysqli_prepare($conn, 'SELECT level, status FROM petugas WHERE id_petugas = ?');
            mysqli_stmt_bind_param($existing_stmt, 'i', $id_petugas);
            mysqli_stmt_execute($existing_stmt);
            mysqli_stmt_bind_result($existing_stmt, $old_level, $old_status);
            if (mysqli_stmt_fetch($existing_stmt)) {
                $existing = ['level' => $old_level, 'status' => $old_status];
            }
            mysqli_stmt_close($existing_stmt);
            if (!$existing) {
                $error = 'Data petugas tidak ditemukan!';
            } elseif ($id_petugas === $current_user_id && ($level !== $old_level || $status !== $old_status)) {
                $error = 'Anda tidak dapat mengubah level atau status akun sendiri!';
            } elseif ($old_level === 'admin' && $old_status === 'active' && ($level !== 'admin' || $status !== 'active')) {
                $active_admin_count = (int)(mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM petugas WHERE level = 'admin' AND status = 'active'"))[0] ?? 0);
                if ($active_admin_count <= 1) {
                    $error = 'Admin aktif terakhir tidak dapat diturunkan levelnya atau dinonaktifkan!';
                }
            }
        }

        if ($error === '') {
            $duplicate_stmt = mysqli_prepare($conn, 'SELECT id_petugas FROM petugas WHERE username = ? AND id_petugas <> ? LIMIT 1');
            mysqli_stmt_bind_param($duplicate_stmt, 'si', $username, $id_petugas);
            mysqli_stmt_execute($duplicate_stmt);
            mysqli_stmt_store_result($duplicate_stmt);
            if (mysqli_stmt_num_rows($duplicate_stmt) > 0) {
                $error = 'Username sudah digunakan!';
            }
            mysqli_stmt_close($duplicate_stmt);
        }

        if ($error !== '') {
            setFlash('danger', $error);
        } elseif ($id_petugas === 0) {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $save_stmt = mysqli_prepare($conn, 'INSERT INTO petugas (username, password, nama_petugas, email, no_telp, level, status) VALUES (?, ?, ?, NULLIF(?, ""), NULLIF(?, ""), ?, ?)');
            mysqli_stmt_bind_param($save_stmt, 'sssssss', $username, $hashed_password, $nama_petugas, $email, $no_telp, $level, $status);
            if (mysqli_stmt_execute($save_stmt)) {
                $saved_id = mysqli_insert_id($conn);
                logActivity('Menambah data petugas', 'petugas', $saved_id);
                setFlash('success', 'Data petugas berhasil ditambahkan!');
            } else {
                setFlash('danger', 'Gagal menyimpan data petugas!');
            }
            mysqli_stmt_close($save_stmt);
        } else {
            if ($password !== '') {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $save_stmt = mysqli_prepare($conn, 'UPDATE petugas SET username = ?, nama_petugas = ?, email = NULLIF(?, ""), no_telp = NULLIF(?, ""), level = ?, status = ?, password = ? WHERE id_petugas = ?');
                mysqli_stmt_bind_param($save_stmt, 'sssssssi', $username, $nama_petugas, $email, $no_telp, $level, $status, $hashed_password, $id_petugas);
            } else {
                $save_stmt = mysqli_prepare($conn, 'UPDATE petugas SET username = ?, nama_petugas = ?, email = NULLIF(?, ""), no_telp = NULLIF(?, ""), level = ?, status = ? WHERE id_petugas = ?');
                mysqli_stmt_bind_param($save_stmt, 'ssssssi', $username, $nama_petugas, $email, $no_telp, $level, $status, $id_petugas);
            }
            if (mysqli_stmt_execute($save_stmt)) {
                logActivity('Mengubah data petugas', 'petugas', $id_petugas);
                setFlash('success', 'Data petugas berhasil diubah!');
            } else {
                setFlash('danger', 'Gagal mengubah data petugas!');
            }
            mysqli_stmt_close($save_stmt);
        }
    }

    header('Location: index.php');
    exit;
}

$page_title = 'Data Petugas';
require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
require_once '../../includes/topbar.php';

// Get data
$query = "SELECT g.*,
          (SELECT COUNT(*) FROM pembayaran WHERE id_petugas = g.id_petugas) as jumlah_transaksi
          FROM petugas g
          ORDER BY g.level, g.nama_petugas";
$result = mysqli_query($conn, $query);
?>

<!-- Page Header (SB Admin Pro style) -->
<header class="page-header page-header-compact page-header-light border-bottom bg-white mb-4">
    <div class="container-xl px-4">
        <div class="page-header-content">
            <div class="row align-items-center justify-content-between pt-3">
                <div class="col-auto mb-3">
                    <h1 class="page-header-title">
                        <div class="page-header-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                        Data Petugas
                    </h1>
                </div>
                <div class="col-12 col-md-auto mb-3">
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#petugasModal"
                        onclick="resetForm()">
                        <i class="fas fa-plus me-1"></i> Tambah Petugas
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
            <h6 class="m-0 font-weight-bold text-primary">Daftar Petugas</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" id="dataTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Username</th>
                            <th>Nama</th>
                            <th>Email</th>
                            <th>Level</th>
                            <th>Transaksi</th>
                            <th>Last Login</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1;
                        while ($row = mysqli_fetch_assoc($result)): ?>
                            <tr>
                                <td><?php echo $no++; ?></td>
                                <td><code><?php echo htmlspecialchars($row['username']); ?></code></td>
                                <td><?php echo htmlspecialchars($row['nama_petugas']); ?></td>
                                <td><?php echo htmlspecialchars($row['email']); ?></td>
                                <td>
                                    <span
                                        class="badge bg-<?php echo $row['level'] == 'admin' ? 'danger' : 'primary'; ?>">
                                        <?php echo ucfirst($row['level']); ?>
                                    </span>
                                </td>
                                <td class="text-center"><?php echo number_format($row['jumlah_transaksi']); ?></td>
                                <td><?php echo $row['last_login'] ? date('d/m/Y H:i', strtotime($row['last_login'])) : '-'; ?>
                                </td>
                                <td class="text-center">
                                    <span
                                        class="badge bg-<?php echo $row['status'] == 'active' ? 'success' : 'secondary'; ?>">
                                        <?php echo ucfirst($row['status']); ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="d-flex justify-content-center align-items-center">
                                        <div class="dropdown no-caret me-2">
                                            <button class="btn btn-datatable btn-icon btn-transparent-dark dropdown-toggle" id="dropdownMenuLink_<?php echo $row['id_petugas']; ?>" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <div class="dropdown-menu dropdown-menu-right shadow animated--fade-in" aria-labelledby="dropdownMenuLink_<?php echo $row['id_petugas']; ?>">
                                                <div class="dropdown-header">Aksi:</div>
                                                <a class="dropdown-item" href="javascript:void(0)" onclick='editPetugas(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, "UTF-8"); ?>)'>
                                                    <i class="fas fa-edit fa-sm fa-fw mr-2 text-gray-400"></i> Edit
                                                </a>
                                            </div>
                                        </div>
                                        <?php if ($row['id_petugas'] != $_SESSION['id_petugas']): ?>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Hapus petugas ini?')">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id_petugas" value="<?php echo (int)$row['id_petugas']; ?>">
                                                <button type="submit" class="btn btn-datatable btn-icon btn-transparent-dark">
                                                    <i class="far fa-trash-alt"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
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
<div class="modal fade" id="petugasModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Tambah Petugas</h5>
                <button class="close" type="button" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form method="POST" action="">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="save">
                <div class="modal-body">
                    <input type="hidden" name="id_petugas" id="id_petugas">

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Username <span class="text-danger">*</span></label>
                                <input type="text" name="username" id="username" class="form-control" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Password <span class="text-danger" id="passReq">*</span></label>
                                <input type="password" name="password" id="password" class="form-control" minlength="6">
                                <small class="text-muted" id="passHelp">Minimal 6 karakter</small>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="nama_petugas" id="nama_petugas" class="form-control" maxlength="100" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Email</label>
                                <input type="email" name="email" id="email" class="form-control" maxlength="100">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>No. Telepon</label>
                                <input type="text" name="no_telp" id="no_telp" class="form-control" maxlength="15" pattern="[0-9+() -]{6,15}">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Level <span class="text-danger">*</span></label>
                                <select name="level" id="level" class="form-control" required>
                                    <option value="petugas">Petugas</option>
                                    <option value="admin">Admin</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Status <span class="text-danger">*</span></label>
                                <select name="status" id="status" class="form-control" required>
                                    <option value="active">Aktif</option>
                                    <option value="inactive">Tidak Aktif</option>
                                </select>
                            </div>
                        </div>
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
    document.getElementById("modalTitle").textContent = "Tambah Petugas";
    document.getElementById("id_petugas").value = "";
    document.getElementById("username").value = "";
    document.getElementById("password").value = "";
    document.getElementById("password").required = true;
    document.getElementById("passReq").style.display = "inline";
    document.getElementById("passHelp").textContent = "Minimal 6 karakter";
    document.getElementById("nama_petugas").value = "";
    document.getElementById("email").value = "";
    document.getElementById("no_telp").value = "";
    document.getElementById("level").value = "petugas";
    document.getElementById("status").value = "active";
}

function editPetugas(data) {
    document.getElementById("modalTitle").textContent = "Edit Petugas";
    document.getElementById("id_petugas").value = data.id_petugas;
    document.getElementById("username").value = data.username;
    document.getElementById("password").value = "";
    document.getElementById("password").required = false;
    document.getElementById("passReq").style.display = "none";
    document.getElementById("passHelp").textContent = "Kosongkan jika tidak ingin mengubah password";
    document.getElementById("nama_petugas").value = data.nama_petugas;
    document.getElementById("email").value = data.email || "";
    document.getElementById("no_telp").value = data.no_telp || "";
    document.getElementById("level").value = data.level;
    document.getElementById("status").value = data.status;
    $("#petugasModal").modal("show");
}
</script>
';

require_once '../../includes/footer.php';
?>
