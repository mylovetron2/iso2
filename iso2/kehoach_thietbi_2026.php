<?php
declare(strict_types=1);

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/ActivityLogger.php';

requireAuth();

// Check permissions (trang Đội dùng quyền riêng kehoach_kiemdinh_doi.view)
$requiredPermission = (defined('KEHOACH_TEAM_MODE') && KEHOACH_TEAM_MODE) ? 'kehoach_kiemdinh_doi.view' : 'kehoach_kiemdinh.view';
if (!hasPermission($requiredPermission)) {
    header('Location: /iso2/index.php?error=no_permission');
    exit;
}

require_once __DIR__ . '/includes/kehoach_nam.php';
require_once __DIR__ . '/includes/loai_thietbi.php';

$db = getDBConnection();
$logger = new ActivityLogger($db);
$success = '';
$error = '';
if (isset($_SESSION['kehoach_pvt_image_import_success']) && is_string($_SESSION['kehoach_pvt_image_import_success'])) {
    $success = $_SESSION['kehoach_pvt_image_import_success'];
    unset($_SESSION['kehoach_pvt_image_import_success']);
}

// === NĂM KẾ HOẠCH (GET/POST nam; mặc định là năm gần nhất đã có kế hoạch) ===
$planYears = kehoachPlanYears($db);
$nam = kehoachResolveYear($_POST['nam'] ?? $_GET['nam'] ?? null, $planYears);
$canEditYears = hasPermission('kehoach_kiemdinh.edit');

// === CHẾ ĐỘ ĐỘI (kehoach_thietbi_doi.php): chỉ thao tác thiết bị thuộc bộ phận của người dùng, trên các năm admin đã tạo ===
$teamMode = defined('KEHOACH_TEAM_MODE') && KEHOACH_TEAM_MODE;
$selfScript = basename($_SERVER['SCRIPT_NAME']);
$teamScope = null; // null = không giới hạn theo bộ phận
if ($teamMode) {
    $canEditYears = false;
    if (!hasAdminAccount()) {
        $stmtMadv = $db->prepare("SELECT madv FROM users WHERE stt = :stt LIMIT 1");
        $stmtMadv->execute([':stt' => $_SESSION['user_id'] ?? 0]);
        $teamScope = kehoachTeamScope((string)($stmtMadv->fetchColumn() ?: ''));
        if (!$teamScope) {
            $noTeamMessage = 'Tài khoản chưa được gán bộ phận (đơn vị) nên không có thiết bị nào để lập kế hoạch. Vui lòng liên hệ quản trị viên.';
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $noTeamMessage]);
            } else {
                $title = 'Kế hoạch kiểm định của Đội';
                require_once __DIR__ . '/views/layouts/header.php';
                echo '<div class="bg-white rounded-lg shadow-md p-6 mb-6" style="color:#856404;">' . htmlspecialchars($noTeamMessage) . '</div>';
                require_once __DIR__ . '/views/layouts/footer.php';
            }
            exit;
        }
    }
    require_once __DIR__ . '/includes/kehoach_doi_tam.php';
    $boPhanChon = is_string($_GET['bophansh'] ?? null) ? trim($_GET['bophansh']) : '';
    $donViTam = keHoachDoiTamDonVi($teamScope, $boPhanChon);
    if ($donViTam !== null && !in_array(2027, $planYears, true)) {
        $planYears[] = 2027;
    }
    if ($planYears && !in_array($nam, $planYears, true)) {
        $nam = max($planYears);
    }
    if ($donViTam !== null && $nam === 2027) {
        $isLocked = file_exists(__DIR__ . '/kehoach_2027_lock.flag');
        $tamCsrf = $_SESSION['kehoach_doi_tam_csrf'] ??= bin2hex(random_bytes(32));
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            header('Content-Type: application/json; charset=UTF-8');
            try {
                if (!is_string($_POST['csrf'] ?? null) || !hash_equals($tamCsrf, $_POST['csrf'])) {
                    http_response_code(403);
                    throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
                }
                if ($isLocked) {
                    http_response_code(403);
                    throw new RuntimeException('Kế hoạch năm 2027 đang bị khóa.');
                }
                $result = keHoachDoiTamGhi($db, $logger, $donViTam, $_POST);
                echo json_encode(['success' => true] + $result, JSON_UNESCAPED_UNICODE);
            } catch (InvalidArgumentException $e) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            } catch (DomainException $e) {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            } catch (PDOException $e) {
                error_log("Không lưu được kế hoạch tạm $donViTam 2027: " . $e->getMessage());
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Không lưu được dữ liệu tạm. Vui lòng xem nhật ký lỗi.'], JSON_UNESCAPED_UNICODE);
            } catch (RuntimeException $e) {
                if (http_response_code() < 400) http_response_code(500);
                echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            http_response_code(405);
            header('Allow: GET, POST');
            exit;
        }
        try {
            $keHoachTam = keHoachDoiTamTai($db, $donViTam);
        } catch (PDOException $e) {
            error_log("Không tải được kế hoạch tạm $donViTam 2027: " . $e->getMessage());
            http_response_code(500);
            exit("Không tải được kế hoạch tạm $donViTam 2027. Vui lòng kiểm tra bảng tạm và nhật ký lỗi.");
        }
        $sortOrder = is_string($_GET['sort'] ?? null) && in_array($_GET['sort'], ['default', 'quarter'], true)
            ? $_GET['sort']
            : 'default';
        if ($sortOrder === 'quarter') {
            $keHoachTam['rows'] = keHoachDoiTamSapXepQuy($keHoachTam['rows']);
        }
        $title = "Kế hoạch kiểm định Đội $donViTam - Năm 2027";
        require __DIR__ . '/views/kehoachthietbi/doi_tam.php';
        exit;
    }
}

$selectedTeamValue = $_GET['bophansh'] ?? $_POST['bophansh'] ?? '';
$selectedTeam = is_string($selectedTeamValue) ? strtoupper(trim($selectedTeamValue)) : '';
$pvtImportPage = $teamMode && $nam === 2027
    && ($teamScope === null ? $selectedTeam === 'PVT' : in_array('PVT', $teamScope, true));

// === LOCK STATE (mỗi năm một cờ khóa riêng) ===
$lockFile = __DIR__ . '/kehoach_' . $nam . '_lock.flag';
$isLocked = file_exists($lockFile);
$canUploadFiles = !$teamMode && (!$isLocked || hasAdminAccount());

// Chế độ Đội: chỉ sửa khi năm đã được admin tạo, chưa khóa, và thiết bị thuộc bộ phận của người dùng
$sttInTeamScope = function ($stt) use ($db, $teamScope): bool {
    if ($teamScope === null) {
        return true;
    }
    $stmt = $db->prepare("SELECT bophansh FROM thietbihckd_iso WHERE stt = :stt LIMIT 1");
    $stmt->execute([':stt' => (int)$stt]);
    $bophan = $stmt->fetchColumn();
    return $bophan !== false && in_array(strtoupper(trim((string)$bophan)), $teamScope, true);
};
$teamDenied = function ($stt) use ($teamMode, $planYears, $nam, $isLocked, $sttInTeamScope): ?string {
    if ($isLocked) {
        return 'Kế hoạch năm ' . $nam . ' đang bị khóa!';
    }
    if (!$teamMode) {
        return null;
    }
    if (!in_array($nam, $planYears, true)) {
        return 'Năm ' . $nam . ' chưa được quản trị viên tạo kế hoạch';
    }
    return $sttInTeamScope($stt) ? null : 'Thiết bị không thuộc bộ phận của bạn';
};

// Xử lý AJAX toggle lock
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_toggle_lock'])) {
    ob_clean();
    header('Content-Type: application/json');
    if ($teamMode) {
        echo json_encode(['success' => false, 'message' => 'Khóa/mở khóa kế hoạch thực hiện tại trang kế hoạch chung']);
        exit;
    }
    $password = $_POST['password'] ?? '';
    $action = $_POST['lock_action'] ?? '';
    if ($action === 'lock') {
        file_put_contents($lockFile, date('Y-m-d H:i:s') . ' by ' . ($_SESSION['username'] ?? 'unknown'));
        echo json_encode(['success' => true, 'locked' => true]);
    } elseif ($action === 'unlock') {
        if ($password === 'iso2@lock') {
            if (file_exists($lockFile)) unlink($lockFile);
            echo json_encode(['success' => true, 'locked' => false]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Sai mật khẩu!']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Hành động không hợp lệ']);
    }
    exit;
}

// Thêm thiết bị mới vào danh mục thietbihckd_iso (trang Đội: chỉ cho bộ phận của người dùng)
$canAddDevice = $teamMode ? ($teamScope === null || !empty($teamScope)) : hasPermission('thietbi.create');
$canEditDevice = $teamMode ? ($teamScope === null || !empty($teamScope)) : (hasPermission('thietbi.edit') || hasAdminAccount());
$deleteDeviceCsrf = $teamMode ? ($_SESSION['kehoach_doi_delete_device_csrf'] ??= bin2hex(random_bytes(32))) : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_delete_device'])) {
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json; charset=UTF-8');
    try {
        if (!$teamMode || !is_string($_POST['csrf'] ?? null) || !hash_equals($deleteDeviceCsrf, $_POST['csrf'])) {
            http_response_code(403);
            throw new DomainException('Phiên không hợp lệ hoặc bạn không có quyền xóa thiết bị.');
        }
        $stt = filter_var($_POST['stt'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($stt === false || $stt === null) {
            http_response_code(400);
            throw new InvalidArgumentException('Thiếu mã thiết bị hợp lệ.');
        }
        if (($denied = $teamDenied($stt)) !== null) {
            http_response_code(403);
            throw new DomainException($denied);
        }
        require_once __DIR__ . '/includes/kehoach_doi_xoa.php';
        $db->beginTransaction();
        keHoachDoiXoaThietBi($db, $logger, $stt, $teamScope);
        $db->commit();
        echo json_encode(['success' => true, 'message' => 'Đã xóa thiết bị và các kế hoạch liên quan.'], JSON_UNESCAPED_UNICODE);
    } catch (DomainException | InvalidArgumentException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if (http_response_code() < 400) http_response_code(409);
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Delete team plan device: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Không thể xóa thiết bị. Vui lòng kiểm tra nhật ký lỗi.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
$pvtImportCsrf = $pvtImportPage
    ? ($_SESSION['kehoach_pvt_import_csrf'] ??= bin2hex(random_bytes(32)))
    : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pvt_image_import'])) {
    try {
        if (!$pvtImportPage || !$canAddDevice) {
            http_response_code(403);
            throw new RuntimeException('Chỉ tài khoản thuộc PVT được nhập kế hoạch PVT năm 2027.');
        }
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($pvtImportCsrf, $_POST['csrf'])) {
            http_response_code(403);
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        if ($isLocked) {
            http_response_code(403);
            throw new RuntimeException('Kế hoạch năm 2027 đang bị khóa.');
        }
        if (!in_array(2027, $planYears, true)) {
            throw new RuntimeException('Năm 2027 chưa được quản trị viên tạo kế hoạch.');
        }
        require_once __DIR__ . '/includes/kehoach_pvt_images.php';
        $result = keHoachPvtImport2027($db, $logger, $lockFile);
        $_SESSION['kehoach_pvt_image_import_success'] = 'Đã nạp 45 thiết bị từ các hình: '
            . $result['devices_new'] . ' thiết bị mới, ' . $result['devices_updated'] . ' thiết bị cập nhật, '
            . $result['plans_written'] . ' kế hoạch đã ghi.';
        $query = ['nam' => 2027];
        if ($teamScope === null) {
            $query['bophansh'] = 'PVT';
        }
        header('Location: ' . $selfScript . '?' . http_build_query($query));
        exit;
    } catch (PDOException $e) {
        error_log('PVT image import 2027 database error: ' . $e->getMessage());
        $error = 'Không thể lưu dữ liệu kế hoạch PVT vào cơ sở dữ liệu. Vui lòng kiểm tra nhật ký lỗi.';
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('PVT image import 2027: ' . $e->getMessage());
        $error = 'Không thể nạp dữ liệu PVT từ hình. Vui lòng kiểm tra nhật ký lỗi.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_add_device'])) {
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');

    $device = [
        'mavattu' => trim((string)($_POST['mavattu'] ?? '')),
        'tenviettat' => trim((string)($_POST['tenviettat'] ?? '')),
        'tenthietbi' => trim((string)($_POST['tenthietbi'] ?? '')),
        'somay' => trim((string)($_POST['somay'] ?? '')),
        'hangsx' => trim((string)($_POST['hangsx'] ?? '')),
        'bophansh' => trim((string)($_POST['bophansh'] ?? '')),
        'chusohuu' => trim((string)($_POST['chusohuu'] ?? '')),
        'loaitb' => trim((string)($_POST['loaitb'] ?? '')) ?: '1',
        'thoihankd' => '12',
        'ngayktnghiemthu' => '1970-01-01 00:00:00',
        'tlkt' => '',
        'danchuan' => 0,
    ];
    // Giống thêm nhiều thiết bị: ký hiệu và mã vật tư mặc định bằng số máy
    if ($device['tenviettat'] === '') $device['tenviettat'] = $device['somay'];
    if ($device['mavattu'] === '') $device['mavattu'] = $device['somay'];
    // TH và CNC đã gộp vào ĐVLTH
    if (in_array(strtoupper($device['bophansh']), ['TH', 'CNC'], true)) $device['bophansh'] = 'ĐVLTH';
    if ($device['chusohuu'] === '') $device['chusohuu'] = $device['bophansh'];

    $message = null;
    if (!$canAddDevice) {
        $message = 'Bạn không có quyền thêm thiết bị';
    } elseif ($isLocked) {
        $message = 'Kế hoạch năm ' . $nam . ' đang bị khóa!';
    } elseif ($teamMode && !in_array($nam, $planYears, true)) {
        $message = 'Năm ' . $nam . ' chưa được quản trị viên tạo kế hoạch';
    } elseif ($device['tenthietbi'] === '' || (!$teamMode && $device['somay'] === '') || $device['bophansh'] === '') {
        $message = $teamMode ? 'Tên thiết bị và bộ phận sử dụng không được để trống'
            : 'Tên thiết bị, số máy và bộ phận sử dụng không được để trống';
    } elseif ($teamScope !== null && !in_array(strtoupper($device['bophansh']), $teamScope, true)) {
        $message = 'Chỉ được thêm thiết bị thuộc bộ phận của bạn';
    }

    if ($message === null) {
        try {
            $duplicate = false;
            if ($device['somay'] !== '') {
                $stmt = $db->prepare("SELECT stt FROM thietbihckd_iso WHERE mavattu = :mavattu AND somay = :somay LIMIT 1");
                $stmt->execute([':mavattu' => $device['mavattu'], ':somay' => $device['somay']]);
                $duplicate = $stmt->fetchColumn() !== false;
            }
            if ($duplicate) {
                $message = 'Thiết bị có mã vật tư và số máy này đã tồn tại';
            } else {
                $columns = array_keys($device);
                $stmt = $db->prepare('INSERT INTO thietbihckd_iso (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')');
                $stmt->execute($device);
                $newStt = (int)$db->lastInsertId();
                $logger->log('thietbihckd_iso', 'INSERT', $newStt, null, $device + ['via' => 'kehoach_thietbi']);
                echo json_encode(['success' => true, 'message' => 'Đã thêm thiết bị', 'stt' => $newStt, 'somay' => $device['somay']]);
                exit;
            }
        } catch (Throwable $e) {
            error_log('Add plan device: ' . $e->getMessage());
            $message = 'Lỗi: ' . $e->getMessage();
        }
    }
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

// Cập nhật thông tin thiết bị trong danh mục từ trang kế hoạch
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_edit_device'])) {
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');

    $stt = (int)($_POST['stt'] ?? 0);
    $device = [
        'mavattu' => trim((string)($_POST['mavattu'] ?? '')),
        'tenviettat' => trim((string)($_POST['tenviettat'] ?? '')),
        'tenthietbi' => trim((string)($_POST['tenthietbi'] ?? '')),
        'somay' => trim((string)($_POST['somay'] ?? '')),
        'hangsx' => trim((string)($_POST['hangsx'] ?? '')),
        'bophansh' => trim((string)($_POST['bophansh'] ?? '')),
        'chusohuu' => trim((string)($_POST['chusohuu'] ?? '')),
        'loaitb' => trim((string)($_POST['loaitb'] ?? '')) ?: '1',
    ];
    if ($device['tenviettat'] === '') $device['tenviettat'] = $device['somay'];
    if ($device['mavattu'] === '') $device['mavattu'] = $device['somay'];
    if (in_array(strtoupper($device['bophansh']), ['TH', 'CNC'], true)) $device['bophansh'] = 'ĐVLTH';
    if ($device['chusohuu'] === '') $device['chusohuu'] = $device['bophansh'];

    $message = null;
    if (!$canEditDevice) {
        $message = 'Bạn không có quyền sửa thiết bị';
    } elseif ($stt <= 0) {
        $message = 'Thiếu STT thiết bị';
    } else {
        $denied = $teamDenied($stt);
        if ($denied !== null) $message = $denied;
    }
    // Trang Đội cho phép để trống số máy khi sửa
    if ($message === null && ($device['tenthietbi'] === '' || (!$teamMode && $device['somay'] === '') || $device['bophansh'] === '')) {
        $message = $teamMode
            ? 'Tên thiết bị và bộ phận sử dụng không được để trống'
            : 'Tên thiết bị, số máy và bộ phận sử dụng không được để trống';
    } elseif ($message === null && $teamScope !== null && !in_array(strtoupper($device['bophansh']), $teamScope, true)) {
        $message = 'Chỉ được sửa thiết bị thuộc bộ phận của bạn';
    }

    if ($message === null) {
        try {
            $stmt = $db->prepare("SELECT * FROM thietbihckd_iso WHERE stt = :stt LIMIT 1");
            $stmt->execute([':stt' => $stt]);
            $old = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$old) {
                $message = 'Không tìm thấy thiết bị';
            } else {
                // Không có số máy thì không xác định được trùng thiết bị
                $duplicate = false;
                if ($device['somay'] !== '') {
                    $stmt = $db->prepare("SELECT stt FROM thietbihckd_iso WHERE mavattu = :mavattu AND somay = :somay AND stt != :stt LIMIT 1");
                    $stmt->execute([':mavattu' => $device['mavattu'], ':somay' => $device['somay'], ':stt' => $stt]);
                    $duplicate = $stmt->fetchColumn() !== false;
                }
                if ($duplicate) {
                    $message = 'Thiết bị có mã vật tư và số máy này đã tồn tại';
                } else {
                    $db->beginTransaction();
                    $stmt = $db->prepare("
                        UPDATE thietbihckd_iso
                        SET mavattu = :mavattu, tenviettat = :tenviettat, tenthietbi = :tenthietbi,
                            somay = :somay, hangsx = :hangsx, bophansh = :bophansh,
                            chusohuu = :chusohuu, loaitb = :loaitb
                        WHERE stt = :stt
                    ");
                    $stmt->execute($device + ['stt' => $stt]);

                    $stmt = $db->prepare("
                        UPDATE kehoach_kiemdinh_2026_iso
                        SET ten_thietbi = :ten_thietbi, ky_hieu = :ky_hieu,
                            hang_sanxuat = :hang_sanxuat, so_may = :so_may
                        WHERE stt = :stt
                    ");
                    $stmt->execute([
                        ':ten_thietbi' => $device['tenthietbi'],
                        ':ky_hieu' => $device['tenviettat'],
                        ':hang_sanxuat' => $device['hangsx'],
                        ':so_may' => $device['somay'],
                        ':stt' => $stt,
                    ]);
                    $logger->log('thietbihckd_iso', 'UPDATE', $stt, $old, $device + ['via' => 'kehoach_thietbi']);
                    $db->commit();
                    echo json_encode(['success' => true, 'message' => 'Đã cập nhật thiết bị']);
                    exit;
                }
            }
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Edit plan device: ' . $e->getMessage());
            $message = 'Lỗi: ' . $e->getMessage();
        }
    }
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

// Tạo dữ liệu năm mới từ năm trước
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_create_year'])) {
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');

    $targetYear = kehoachNormalizeYear($_POST['target_year'] ?? null);
    $sourceYear = kehoachNormalizeYear($_POST['source_year'] ?? null);
    if (!$canEditYears) {
        echo json_encode(['success' => false, 'message' => 'Bạn không có quyền tạo dữ liệu năm mới']);
    } elseif ($targetYear === null || $sourceYear === null || $targetYear === $sourceYear) {
        echo json_encode(['success' => false, 'message' => 'Năm nguồn hoặc năm đích không hợp lệ']);
    } elseif (file_exists(__DIR__ . '/kehoach_' . $targetYear . '_lock.flag')) {
        echo json_encode(['success' => false, 'message' => "Kế hoạch năm $targetYear đang bị khóa!"]);
    } else {
        try {
            $result = kehoachCopyYear($db, $sourceYear, $targetYear, $logger);
            $created = $result['from_plan'] + $result['from_inspection'];
            $message = "Đã tạo $created kế hoạch năm $targetYear: {$result['from_plan']} từ kế hoạch năm $sourceYear, "
                . "{$result['from_inspection']} từ tháng đã kiểm định năm $sourceYear.";
            if ($result['skipped_existing'] > 0) {
                $message .= " Bỏ qua {$result['skipped_existing']} thiết bị đã có kế hoạch năm $targetYear.";
            }
            if ($result['skipped_missing_device'] > 0) {
                $message .= " Bỏ qua {$result['skipped_missing_device']} thiết bị không còn trong danh mục.";
            }
            echo json_encode(['success' => true, 'message' => $message, 'year' => $targetYear] + $result);
        } catch (Throwable $e) {
            error_log('Create plan year: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()]);
        }
    }
    exit;
}

// === HỒ SƠ ĐÍNH KÈM (ảnh, PDF) - lưu trong thư mục KDHC<năm kế hoạch> ===
define('KEHOACH_NAM', $nam);
const KEHOACH_FILE_MAX_SIZE = 20 * 1024 * 1024;
const KEHOACH_FILE_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];

function kehoachFileDir(): string {
    return __DIR__ . '/uploads/KDHC' . KEHOACH_NAM;
}

function kehoachFileUrl(string $storedName): string {
    return '/iso2/uploads/KDHC' . KEHOACH_NAM . '/' . rawurlencode($storedName);
}

// Tên file lưu: <stt>_<timestamp>_<tên gốc đã làm sạch>
function kehoachListFiles(int $stt): array {
    $files = [];
    foreach (glob(kehoachFileDir() . '/' . $stt . '_*') ?: [] as $path) {
        $base = basename($path);
        if (!preg_match('/^' . $stt . '_(\d+)_(.+)$/', $base, $m)) {
            continue;
        }
        $files[] = [
            'name' => $base,
            'original' => $m[2],
            'url' => kehoachFileUrl($base),
            'is_pdf' => strtolower(pathinfo($base, PATHINFO_EXTENSION)) === 'pdf',
            'size' => filesize($path),
            'time' => (int)$m[1],
        ];
    }
    usort($files, fn($a, $b) => $a['time'] <=> $b['time']);
    return $files;
}

function kehoachEquipmentSttsWithFiles(): array {
    $stts = [];
    foreach (glob(kehoachFileDir() . '/*') ?: [] as $path) {
        if (is_file($path) && preg_match('/^(\d+)_\d+_.+$/', basename($path), $matches)) {
            $stts[] = (int)$matches[1];
        }
    }
    return array_values(array_unique($stts));
}

function kehoachIniBytes(string $value): int {
    $number = (int)$value;
    switch (strtolower(substr(trim($value), -1))) {
        case 'g': return $number * 1024 * 1024 * 1024;
        case 'm': return $number * 1024 * 1024;
        case 'k': return $number * 1024;
    }
    return $number;
}

// Request vượt post_max_size thì PHP bỏ toàn bộ $_POST/$_FILES, trang trả HTML thay vì JSON
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && !$_FILES
    && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
    && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') === 0
    && kehoachIniBytes((string)ini_get('post_max_size')) > 0
    && (int)$_SERVER['CONTENT_LENGTH'] > kehoachIniBytes((string)ini_get('post_max_size'))) {
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Dung lượng tải lên vượt giới hạn máy chủ (post_max_size = ' . ini_get('post_max_size') . ')']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_file_action'])) {
    if (ob_get_level()) ob_clean();
    header('Content-Type: application/json');
    ini_set('display_errors', '0');

    $fileAction = $_POST['ajax_file_action'];
    $stt = (int)($_POST['stt'] ?? 0);
    if ($stt <= 0) {
        echo json_encode(['success' => false, 'message' => 'Thiếu STT thiết bị']);
        exit;
    }

    if ($teamMode && !$sttInTeamScope($stt)) {
        echo json_encode(['success' => false, 'message' => 'Thiết bị không thuộc bộ phận của bạn']);
        exit;
    }

    if ($fileAction === 'list') {
        echo json_encode(['success' => true, 'files' => kehoachListFiles($stt)]);
        exit;
    }

    if ($isLocked && !($fileAction === 'upload' && $canUploadFiles)) {
        echo json_encode(['success' => false, 'message' => 'Kế hoạch năm ' . $nam . ' đang bị khóa!']);
        exit;
    }

    if ($teamMode) {
        echo json_encode(['success' => false, 'message' => 'Trang của Đội chỉ cho xem hồ sơ, không tải lên hoặc xóa']);
        exit;
    }

    if ($fileAction === 'upload') {
        $dir = kehoachFileDir();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            echo json_encode(['success' => false, 'message' => 'Không tạo được thư mục lưu file']);
            exit;
        }

        $uploaded = $_FILES['files'] ?? null;
        if (!$uploaded || !is_array($uploaded['name'])) {
            echo json_encode(['success' => false, 'message' => 'Chưa chọn file']);
            exit;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $allowedMime = [
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
            'gif' => ['image/gif'], 'webp' => ['image/webp'], 'pdf' => ['application/pdf'],
        ];
        $saved = 0;
        $errors = [];
        foreach ($uploaded['name'] as $i => $origName) {
            if ($uploaded['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($uploaded['error'][$i] !== UPLOAD_ERR_OK) {
                $uploadErrors = [
                    UPLOAD_ERR_INI_SIZE => 'vượt upload_max_filesize của máy chủ (' . ini_get('upload_max_filesize') . ')',
                    UPLOAD_ERR_FORM_SIZE => 'vượt dung lượng cho phép',
                    UPLOAD_ERR_PARTIAL => 'file tải lên không đầy đủ',
                    UPLOAD_ERR_NO_TMP_DIR => 'máy chủ thiếu thư mục tạm',
                    UPLOAD_ERR_CANT_WRITE => 'máy chủ không ghi được file',
                ];
                $errors[] = "$origName: " . ($uploadErrors[$uploaded['error'][$i]] ?? 'lỗi upload');
                continue;
            }
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if (!in_array($ext, KEHOACH_FILE_EXT, true)) {
                $errors[] = "$origName: chỉ cho phép ảnh (jpg, png, gif, webp) và PDF";
                continue;
            }
            if ($uploaded['size'][$i] > KEHOACH_FILE_MAX_SIZE) {
                $errors[] = "$origName: vượt quá 20MB";
                continue;
            }
            if (!in_array($finfo->file($uploaded['tmp_name'][$i]), $allowedMime[$ext], true)) {
                $errors[] = "$origName: nội dung file không hợp lệ";
                continue;
            }
            if ($ext !== 'pdf') {
                try {
                    $imageHelper = __DIR__ . '/includes/kehoach_image.php';
                    if (!is_readable($imageHelper)) {
                        throw new RuntimeException('Thiếu bộ xử lý ảnh. Vui lòng tải file includes/kehoach_image.php lên máy chủ.');
                    }
                    require_once $imageHelper;
                    // Ảnh camera độ phân giải cao cần nhiều bộ nhớ khi giải mã bằng GD
                    ini_set('memory_limit', '512M');
                    resizeKehoachImage($uploaded['tmp_name'][$i], $ext);
                } catch (RuntimeException $e) {
                    error_log('Plan image upload: ' . $e->getMessage());
                    $errors[] = "$origName: " . $e->getMessage();
                    continue;
                }
            }
            $baseName = preg_replace('/[^A-Za-z0-9_.-]+/', '_', pathinfo($origName, PATHINFO_FILENAME));
            $baseName = trim(substr($baseName, 0, 80), '._') ?: 'file';
            $stored = $stt . '_' . time() . sprintf('%02d', $i) . '_' . $baseName . '.' . $ext;
            if (move_uploaded_file($uploaded['tmp_name'][$i], $dir . '/' . $stored)) {
                $saved++;
                $logger->log('kehoach_kiemdinh_2026_files', 'INSERT', null, null,
                    ['stt' => $stt, 'file' => $stored, 'nam_kehoach' => KEHOACH_NAM]);
            } else {
                $errors[] = "$origName: không lưu được file";
            }
        }
        echo json_encode([
            'success' => $saved > 0,
            'message' => $saved > 0 ? "Đã tải lên $saved file" . ($errors ? '. Lỗi: ' . implode('; ', $errors) : '') : implode('; ', $errors ?: ['Chưa chọn file']),
            'files' => kehoachListFiles($stt),
        ]);
        exit;
    }

    if ($fileAction === 'delete') {
        $name = basename((string)($_POST['name'] ?? ''));
        $path = kehoachFileDir() . '/' . $name;
        if (!preg_match('/^' . $stt . '_\d+_[^\/\\\\]+$/', $name) || !is_file($path)) {
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy file']);
            exit;
        }
        unlink($path);
        $logger->log('kehoach_kiemdinh_2026_files', 'DELETE', null, null,
            ['stt' => $stt, 'file' => $name, 'nam_kehoach' => KEHOACH_NAM]);
        echo json_encode(['success' => true, 'message' => 'Đã xóa file', 'files' => kehoachListFiles($stt)]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Hành động không hợp lệ']);
    exit;
}

// Xử lý AJAX - Lưu từng thiết bị
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_save'])) {
    ob_clean();
    header('Content-Type: application/json');
    
    try {
        $stt = $_POST['stt'] ?? '';
        $thangThuchien = $_POST['thang_thuchien'] ?? '';
        $thangDot2 = $_POST['thang_dot2'] ?? '';
        $donviThuchien = $_POST['donvi_thuchien'] ?? '';
        $chusohuuInput = $_POST['chusohuu'] ?? '';
        
        if (empty($stt)) {
            echo json_encode(['success' => false, 'message' => 'Thiếu STT thiết bị']);
            exit;
        }
        
        // Lấy thông tin thiết bị từ master table
        $stmtTB = $db->prepare("SELECT * FROM thietbihckd_iso WHERE stt = :stt LIMIT 1");
        $stmtTB->execute([':stt' => $stt]);
        $thietbi = $stmtTB->fetch(PDO::FETCH_ASSOC);
        
        if (!$thietbi) {
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy thiết bị']);
            exit;
        }

        if (($denied = $teamDenied($stt)) !== null) {
            echo json_encode(['success' => false, 'message' => $denied]);
            exit;
        }
        
        $db->beginTransaction();
        
        // Cập nhật chủ sở hữu vào master table nếu có thay đổi
        if ($chusohuuInput !== '') {
            $stmtUpdate = $db->prepare("UPDATE thietbihckd_iso SET chusohuu = :chusohuu WHERE stt = :stt");
            $stmtUpdate->execute([':chusohuu' => $chusohuuInput, ':stt' => $stt]);
        }
        
        // Xóa kế hoạch cũ của thiết bị này trong năm đang chọn (join qua stt)
        $stmtDelete = $db->prepare("DELETE FROM kehoach_kiemdinh_2026_iso WHERE stt = :stt AND nam_kehoach = :nam");
        $stmtDelete->execute([':stt' => $stt, ':nam' => $nam]);
        
        // Nếu có chọn ít nhất 1 tháng, thêm kế hoạch mới
        if (!empty($thangThuchien)) {
            $stmt = $db->prepare("
                INSERT INTO kehoach_kiemdinh_2026_iso 
                (stt, ten_thietbi, ky_hieu, hang_sanxuat, so_may, thang_thuchien, thang_dot2, donvi_thuchien, ghichu, nam_kehoach)
                VALUES (:stt, :ten_thietbi, :ky_hieu, :hang_sanxuat, :so_may, :thang_thuchien, :thang_dot2, :donvi_thuchien, :ghichu, :nam)
            ");
            
            $stmt->execute([
                ':nam' => $nam,
                ':stt' => $stt,
                ':ten_thietbi' => $thietbi['tenthietbi'],
                ':ky_hieu' => $thietbi['tenviettat'] ?? '',
                ':hang_sanxuat' => $thietbi['hangsx'] ?? '',
                ':so_may' => $thietbi['somay'] ?? '',
                ':thang_thuchien' => $thangThuchien ? (int)$thangThuchien : null,
                ':thang_dot2' => $thangDot2 ? (int)$thangDot2 : null,
                ':donvi_thuchien' => $donviThuchien,
                ':ghichu' => 'Mã vật tư: ' . ($thietbi['mavattu'] ?? '') . ' - Chủ sở hữu: ' . ($thietbi['chusohuu'] ?? '')
            ]);
            
            // Log activity
            $logger->log(
                'kehoach_kiemdinh_2026_iso',
                'INSERT',
                null,
                null,
                [
                    'stt' => $stt,
                    'ten_thietbi' => $thietbi['tenthietbi'],
                    'mavattu' => $thietbi['mavattu'] ?? '',
                    'thang_thuchien' => $thangThuchien ? (int)$thangThuchien : null,
                    'thang_dot2' => $thangDot2 ? (int)$thangDot2 : null,
                    'nam_kehoach' => $nam
                ]
            );
        }
        
        $db->commit();
        echo json_encode(['success' => true, 'message' => 'Đã lưu thành công!']);
        
    } catch (Exception $e) {
        $db->rollBack();
        echo json_encode(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()]);
    }
    exit;
}

// Xử lý AJAX - Xóa kế hoạch của thiết bị
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_delete'])) {
    ob_clean();
    header('Content-Type: application/json');
    
    try {
        $stt = $_POST['stt'] ?? '';
        
        if (empty($stt)) {
            echo json_encode(['success' => false, 'message' => 'Thiếu STT thiết bị']);
            exit;
        }

        if (($denied = $teamDenied($stt)) !== null) {
            echo json_encode(['success' => false, 'message' => $denied]);
            exit;
        }
        
        $db->beginTransaction();
        
        // Xóa tất cả kế hoạch của thiết bị này trong năm đang chọn
        $stmtDelete = $db->prepare("DELETE FROM kehoach_kiemdinh_2026_iso WHERE stt = :stt AND nam_kehoach = :nam");
        $stmtDelete->execute([':stt' => $stt, ':nam' => $nam]);
        
        $deletedCount = $stmtDelete->rowCount();
        
        // Log activity
        $logger->log(
            'kehoach_kiemdinh_2026_iso',
            'DELETE',
            null,
            null,
            [
                'stt' => $stt,
                'deleted_count' => $deletedCount,
                'nam_kehoach' => $nam
            ]
        );
        
        $db->commit();
        echo json_encode(['success' => true, 'message' => "Đã xóa {$deletedCount} kế hoạch thành công!"]);
        
    } catch (Exception $e) {
        $db->rollBack();
        echo json_encode(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()]);
    }
    exit;
}

// AJAX: Bulk delete multiple equipment plans
if (isset($_POST['ajax_bulk_delete'])) {
    ob_clean(); // Clear any output buffer
    header('Content-Type: application/json');
    
    $sttList = $_POST['stt_list'] ?? [];
    
    if (empty($sttList) || !is_array($sttList)) {
        echo json_encode(['success' => false, 'message' => 'Không có thiết bị nào được chọn']);
        exit;
    }
    
    try {
        foreach ($sttList as $stt) {
            if (($denied = $teamDenied($stt)) !== null) {
                echo json_encode(['success' => false, 'message' => $denied]);
                exit;
            }
        }

        $db->beginTransaction();
        
        $deletedCount = 0;
        foreach ($sttList as $stt) {
            // Get device info from master table
            $stmtInfo = $db->prepare("SELECT tenthietbi FROM thietbihckd_iso WHERE stt = :stt LIMIT 1");
            $stmtInfo->execute([':stt' => $stt]);
            $deviceInfo = $stmtInfo->fetch(PDO::FETCH_ASSOC);
            
            if ($deviceInfo) {
                // Delete all planning records for this device
                $stmtDelete = $db->prepare("DELETE FROM kehoach_kiemdinh_2026_iso WHERE stt = :stt AND nam_kehoach = :nam");
                $stmtDelete->execute([':stt' => $stt, ':nam' => $nam]);
                
                $rowsDeleted = $stmtDelete->rowCount();
                if ($rowsDeleted > 0) {
                    $deletedCount++;
                    
                    // Log activity
                    $logger->log(
                        'kehoach_kiemdinh_2026',
                        'delete_bulk',
                        (int)$stt,
                        null,
                        ['ten_thietbi' => $deviceInfo['tenthietbi'], 'rows_deleted' => $rowsDeleted, 'nam_kehoach' => $nam]
                    );
                }
            }
        }
        
        $db->commit();
        
        if ($deletedCount > 0) {
            echo json_encode(['success' => true, 'message' => "Đã xóa kế hoạch của {$deletedCount} thiết bị"]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Không có kế hoạch nào để xóa. Các thiết bị đã chọn chưa có kế hoạch.']);
        }
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        echo json_encode(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()]);
        exit;
    }
}

// Xử lý POST - Lưu kế hoạch
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_plan'])) {
    try {
        $db->beginTransaction();
        
        $stmt = $db->prepare("
            INSERT INTO kehoach_kiemdinh_2026_iso 
            (stt, ten_thietbi, ky_hieu, hang_sanxuat, so_may, thang_thuchien, thang_dot2, donvi_thuchien, ghichu, nam_kehoach)
            VALUES (:stt, :ten_thietbi, :ky_hieu, :hang_sanxuat, :so_may, :thang_thuchien, :thang_dot2, :donvi_thuchien, :ghichu, :nam)
        ");
        
        $count = 0;
        $removed = 0;
        // Thiết bị bỏ chọn hết tháng không gửi mảng thietbi[stt], nên lấy danh sách dòng từ cả ô nơi thực hiện
        $postedStts = array_unique(array_merge(
            array_keys($_POST['thietbi'] ?? []),
            array_keys($_POST['donvi_thuchien'] ?? [])
        ));
        foreach ($postedStts as $stt) {
            $stt = (int)$stt;
            if ($stt <= 0) continue;
            $selectedMonths = $_POST['thietbi'][$stt] ?? [];
            if (!is_array($selectedMonths)) $selectedMonths = [];

            // Lấy thông tin thiết bị từ master table (join qua stt)
            $stmtTB = $db->prepare("SELECT * FROM thietbihckd_iso WHERE stt = :stt LIMIT 1");
            $stmtTB->execute([':stt' => $stt]);
            $thietbi = $stmtTB->fetch(PDO::FETCH_ASSOC);
            
            if (!$thietbi) continue;

            if (($denied = $teamDenied($stt)) !== null) {
                throw new RuntimeException($denied);
            }

            // Cập nhật chủ sở hữu vào master table nếu có
            if (isset($_POST['chusohuu'][$stt]) && $_POST['chusohuu'][$stt] !== '') {
                $stmtUpdateCSH = $db->prepare("UPDATE thietbihckd_iso SET chusohuu = :chusohuu WHERE stt = :stt");
                $stmtUpdateCSH->execute([':chusohuu' => $_POST['chusohuu'][$stt], ':stt' => $stt]);
            }
            
            // Xóa kế hoạch cũ của thiết bị này
            $stmtDelete = $db->prepare("DELETE FROM kehoach_kiemdinh_2026_iso WHERE stt = :stt AND nam_kehoach = :nam");
            $stmtDelete->execute([':stt' => $stt, ':nam' => $nam]);

            // Không còn tháng nào được chọn: kế hoạch cũ (nếu có) bị xóa
            if (!$selectedMonths) {
                if ($stmtDelete->rowCount() > 0) {
                    $removed++;
                    $logger->log(
                        'kehoach_kiemdinh_2026_iso',
                        'DELETE',
                        null,
                        null,
                        ['stt' => $stt, 'ten_thietbi' => $thietbi['tenthietbi'], 'nam_kehoach' => $nam]
                    );
                }
                continue;
            }
            
            // Sắp xếp tháng đã chọn (nhỏ -> lớn)
            $sortedMonths = array_map('intval', $selectedMonths);
            sort($sortedMonths);
            
            // Tháng nhỏ hơn -> thang_thuchien, tháng lớn hơn -> thang_dot2
            $thang1 = isset($sortedMonths[0]) ? $sortedMonths[0] : null;
            $thang2 = isset($sortedMonths[1]) ? $sortedMonths[1] : null;
            
            // Lưu kế hoạch
            $stmt->execute([
                ':nam' => $nam,
                ':stt' => $stt,
                ':ten_thietbi' => $thietbi['tenthietbi'],
                ':ky_hieu' => $thietbi['tenviettat'] ?? '',
                ':hang_sanxuat' => $thietbi['hangsx'] ?? '',
                ':so_may' => $thietbi['somay'] ?? '',
                ':thang_thuchien' => $thang1,
                ':thang_dot2' => $thang2,
                ':donvi_thuchien' => $_POST['donvi_thuchien'][$stt] ?? '',
                ':ghichu' => 'Mã vật tư: ' . ($thietbi['mavattu'] ?? '') . ' - Chủ sở hữu: ' . ($thietbi['chusohuu'] ?? '')
            ]);
            
            // Log activity
            $logger->log(
                'kehoach_kiemdinh_2026_iso',
                'INSERT',
                null,
                null,
                [
                    'stt' => $stt,
                    'ten_thietbi' => $thietbi['tenthietbi'],
                    'mavattu' => $thietbi['mavattu'] ?? '',
                    'thang_thuchien' => $thang1,
                    'nam_kehoach' => $nam
                ]
            );
            
            $count++;
        }
        
        $db->commit();
        $success = $count + $removed > 0
            ? "Đã lưu {$count} kế hoạch kiểm định năm {$nam}" . ($removed > 0 ? ", đã xóa {$removed} kế hoạch do bỏ chọn hết tháng" : '') . '!'
            : "Không có thay đổi kế hoạch kiểm định năm {$nam}.";
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = "Lỗi khi lưu dữ liệu: " . $e->getMessage();
        error_log("Error saving plan: " . $e->getMessage());
    }
}

// Lấy danh sách thiết bị
$search = $_GET['search'] ?? '';
$loaitb = $_GET['loaitb'] ?? '';
$bophansh = $teamScope !== null ? '' : ($_GET['bophansh'] ?? '');
$hosoFilter = (!$teamMode && in_array($_GET['hoso'] ?? '', ['co', 'chua'], true)) ? $_GET['hoso'] : '';
$kehoachFilter = $_GET['kehoach'] ?? 'co'; // '' = tất cả
$teamSortOptions = $teamMode ? ['default', 'quarter'] : ['default', 'doith', 'quarter', 'mavattu'];
$sortOrder = in_array($_GET['sort'] ?? '', $teamSortOptions, true)
    ? $_GET['sort']
    : 'default';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = 50;
$offset = ($page - 1) * $limit;

// Nếu có search hoặc chọn sắp xếp Đội TH thì hiển thị tất cả (không phân trang)
$showAll = $search !== '' || $sortOrder === 'doith';

// Thứ tự số máy của Đội TH
$doiThOrder = [
    'EA15263', 'EA15268', 'EA15260', '4305', 'PJ1964', 'RG2817', 'RG2818', 'RG2819',
    '14939', '15262', '15269', '15195', '16907', '1520', '1687',
    '33710104', '33710108', '47510141', '60480178', '62340171', '260', '1',
    '02(01694)', '03(01695)', '5',
    'VSP-02 x 2 cái VSP-03 x 1 cái', 'VSP-03',
    'VSP-02 x 2 cái VSP-03 x 1 cái', 'Máy nén khí di động', 'Bể test áp suất',
    'WLU-16', 'WLU-18 x 2 cái', 'WLU-18', 'WLU-17', 'WLU-21',
    'WLU – 10.1', 'WLU – 10.2', 'WLU – 11.1', 'WLU – 11.2',
    'WLU – 12.1', 'WLU – 12.2', 'WLU – 22.1', 'WLU – 22.2', 'WLU – 22.4'
];

$where = ['1=1'];
$params = [];

if ($search !== '') {
    [$searchClause, $searchParams] = kehoachEquipmentSearch($search);
    $where[] = $searchClause;
    $params += $searchParams;
}

if ($loaitb === '1-5') {
    $where[] = "COALESCE(TRIM(loaitb), '') <> '6'";
} elseif ($loaitb) {
    $where[] = "loaitb = :loaitb";
    $params[':loaitb'] = $loaitb;
}

if ($teamScope !== null) {
    $scopePlaceholders = [];
    foreach ($teamScope as $i => $value) {
        $scopePlaceholders[] = ':team_scope' . $i;
        $params[':team_scope' . $i] = $value;
    }
    $where[] = 'UPPER(TRIM(bophansh)) IN (' . implode(',', $scopePlaceholders) . ')';
} elseif ($bophansh === '__dvl_tonghop__') {
    $where[] = "bophansh IN ('CNC', 'TH', 'DVLTH', 'ĐVLTH')";
} elseif ($bophansh === '__xdt_xck__') {
    $where[] = "bophansh IN ('XDT', 'XCK')";
} elseif ($bophansh) {
    $bophanPlaceholders = [];
    foreach (kehoachBoPhanMatchValues($bophansh) as $i => $value) {
        $bophanPlaceholders[] = ':bophansh' . $i;
        $params[':bophansh' . $i] = $value;
    }
    $where[] = 'bophansh IN (' . implode(',', $bophanPlaceholders) . ')';
}

if ($hosoFilter === 'co' || $hosoFilter === 'chua') {
    $sttsWithFiles = kehoachEquipmentSttsWithFiles();
    if ($sttsWithFiles) {
        $where[] = 't.stt ' . ($hosoFilter === 'co' ? 'IN' : 'NOT IN') . ' (' . implode(',', $sttsWithFiles) . ')';
    } elseif ($hosoFilter === 'co') {
        $where[] = '1 = 0';
    }
}

$whereClause = implode(' AND ', $where);

// Filter theo tình trạng kế hoạch
$havingClause = '';
if ($kehoachFilter === 'co') {
    $havingClause = 'HAVING planned_months IS NOT NULL';
} elseif ($kehoachFilter === 'chua') {
    $havingClause = 'HAVING planned_months IS NULL';
} elseif ($kehoachFilter === 'co_chua_th') {
    $havingClause = 'HAVING planned_months IS NOT NULL AND inspection_count = 0';
}

// Đếm tổng số thiết bị (có join kehoach để HAVING hoạt động đúng)
if ($havingClause) {
    $countSql = "SELECT COUNT(*) as total FROM (
        SELECT t.stt,
            GROUP_CONCAT(DISTINCT k.thang_thuchien ORDER BY k.thang_thuchien) as planned_months,
            COUNT(DISTINCT h.stt) as inspection_count
        FROM thietbihckd_iso t
        LEFT JOIN kehoach_kiemdinh_2026_iso k ON t.stt = k.stt AND k.nam_kehoach = $nam
        LEFT JOIN hosohckd_iso h ON (h.thietbi_stt = t.stt
            OR (h.thietbi_stt IS NULL AND h.tenmay = t.mavattu))
            AND YEAR(h.ngayhc) = $nam
        WHERE $whereClause
        GROUP BY t.stt
        $havingClause
    ) sub";
} else {
    $countSql = "SELECT COUNT(DISTINCT t.stt) as total
                 FROM thietbihckd_iso t
                 WHERE $whereClause";
}
$countStmt = $db->prepare($countSql);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetch(PDO::FETCH_ASSOC)['total'];
$totalPages = ceil($totalRecords / $limit);

// Không phân trang nếu có search hoặc sắp xếp Đội TH
$limitClause = $showAll ? '' : "LIMIT $limit OFFSET $offset";

// Xác định ORDER BY clause
if ($sortOrder === 'doith') {
    $orderByClause = 'ORDER BY t.stt';
} elseif ($sortOrder === 'quarter') {
    $firstMonthExpression = 'MIN(CAST(k.thang_thuchien AS UNSIGNED))';
    $orderByClause = "ORDER BY
        t.loaitb ASC,
        CASE
            WHEN $firstMonthExpression IS NULL THEN 5
            WHEN $firstMonthExpression BETWEEN 1 AND 3 THEN 1
            WHEN $firstMonthExpression BETWEEN 4 AND 6 THEN 2
            WHEN $firstMonthExpression BETWEEN 7 AND 9 THEN 3
            ELSE 4
        END ASC,
        $firstMonthExpression ASC,
        t.tenthietbi ASC";
} elseif ($sortOrder === 'mavattu') {
    $orderByClause = 'ORDER BY t.mavattu ASC, t.stt ASC';
} else {
    $orderByClause = 'ORDER BY first_month ASC, t.loaitb, t.tenthietbi';
}

$sql = "SELECT t.*, 
        GROUP_CONCAT(DISTINCT k.thang_thuchien ORDER BY k.thang_thuchien) as planned_months,
        GROUP_CONCAT(DISTINCT k.thang_dot2 ORDER BY k.thang_dot2) as planned_months_dot2,
        MIN(CAST(k.thang_thuchien AS UNSIGNED)) as first_month,
        MAX(k.donvi_thuchien) as donvi_thuchien,
        GROUP_CONCAT(DISTINCT MONTH(h.ngayhc) ORDER BY h.ngayhc) as inspected_months,
        COUNT(DISTINCT h.stt) as inspection_count
        FROM thietbihckd_iso t
        LEFT JOIN kehoach_kiemdinh_2026_iso k ON t.stt = k.stt AND k.nam_kehoach = $nam
        LEFT JOIN hosohckd_iso h ON (h.thietbi_stt = t.stt
            OR (h.thietbi_stt IS NULL AND h.tenmay = t.mavattu))
            AND YEAR(h.ngayhc) = $nam
        WHERE $whereClause
        GROUP BY t.stt
        $havingClause
        $orderByClause
        $limitClause";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$thietbiList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Sắp xếp theo thứ tự Đội TH nếu được chọn
if ($sortOrder === 'doith') {
    // Tạo map index cho sorting
    $orderMap = array_flip($doiThOrder);
    
    usort($thietbiList, function($a, $b) use ($orderMap) {
        $somayA = $a['somay'] ?? '';
        $somayB = $b['somay'] ?? '';
        
        $indexA = isset($orderMap[$somayA]) ? $orderMap[$somayA] : 9999;
        $indexB = isset($orderMap[$somayB]) ? $orderMap[$somayB] : 9999;
        
        return $indexA <=> $indexB;
    });
}

// Chế độ Đội: các tháng đã kiểm định của năm trước (để đối chiếu khi lập kế hoạch)
$prevInspected = [];
if ($teamMode && $thietbiList) {
    $prevIds = implode(',', array_map(static fn($row) => (int)$row['stt'], $thietbiList));
    $stmtPrev = $db->prepare("SELECT t.stt, MONTH(h.ngayhc) AS thang
        FROM thietbihckd_iso t
        JOIN hosohckd_iso h ON (h.thietbi_stt = t.stt OR (h.thietbi_stt IS NULL AND h.tenmay = t.mavattu))
        WHERE t.stt IN ($prevIds) AND h.ngayhc >= :start AND h.ngayhc < :end
        GROUP BY t.stt, MONTH(h.ngayhc)");
    $stmtPrev->execute([':start' => sprintf('%04d-01-01', $nam - 1), ':end' => sprintf('%04d-01-01', $nam)]);
    foreach ($stmtPrev->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $prevInspected[(int)$row['stt']][(int)$row['thang']] = true;
    }
}

// Thống kê trên toàn bộ kết quả lọc (không phụ thuộc phân trang)
$statsSql = "SELECT t.stt,
        GROUP_CONCAT(DISTINCT k.thang_thuchien) as planned_months,
        GROUP_CONCAT(DISTINCT k.thang_dot2) as planned_months_dot2,
        GROUP_CONCAT(DISTINCT MONTH(h.ngayhc)) as inspected_months,
        COUNT(DISTINCT h.stt) as inspection_count
        FROM thietbihckd_iso t
        LEFT JOIN kehoach_kiemdinh_2026_iso k ON t.stt = k.stt AND k.nam_kehoach = $nam
        LEFT JOIN hosohckd_iso h ON (h.thietbi_stt = t.stt
            OR (h.thietbi_stt IS NULL AND h.tenmay = t.mavattu))
            AND YEAR(h.ngayhc) = $nam
        WHERE $whereClause
        GROUP BY t.stt
        $havingClause";
$statsStmt = $db->prepare($statsSql);
$statsStmt->execute($params);
$stats = ['total' => 0, 'planned' => 0, 'not_planned' => 0, 'inspected' => 0, 'planned_inspected' => 0];
foreach ($statsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $stats['total']++;
    $isPlanned = $row['planned_months'] !== null;
    $isInspected = (int)$row['inspection_count'] > 0;
    $stats[$isPlanned ? 'planned' : 'not_planned']++;
    if ($isInspected) {
        $stats['inspected']++;
        if ($isPlanned) $stats['planned_inspected']++;
    }
}
$stats['planned_not_inspected'] = $stats['planned'] - $stats['planned_inspected'];
$pctOfTotal = $stats['total'] > 0 ? round($stats['inspected'] * 100 / $stats['total'], 1) : 0;
$pctOfPlanned = $stats['planned'] > 0 ? round($stats['planned_inspected'] * 100 / $stats['planned'], 1) : 0;
// Lấy danh sách loại TB và bộ phận
$loaiTBOptions = getLoaiThietBiOptions($db);
$loaiTBListParams = [];
if ($teamScope !== null) {
    $loaiTBScopePlaceholders = [];
    foreach ($teamScope as $i => $value) {
        $loaiTBScopePlaceholders[] = ':loai_tb_team_scope_' . $i;
        $loaiTBListParams[':loai_tb_team_scope_' . $i] = $value;
    }
    $loaiTBListSql = "SELECT DISTINCT loaitb
        FROM thietbihckd_iso
        WHERE loaitb != ''
          AND UPPER(TRIM(bophansh)) IN (" . implode(',', $loaiTBScopePlaceholders) . ")
        ORDER BY loaitb";
} else {
    $loaiTBListSql = "SELECT DISTINCT loaitb
        FROM thietbihckd_iso
        WHERE loaitb != ''
        ORDER BY loaitb";
}
$loaiTBListStmt = $db->prepare($loaiTBListSql);
$loaiTBListStmt->execute($loaiTBListParams);
$loaiTBList = $loaiTBListStmt->fetchAll(PDO::FETCH_COLUMN);
$boPhanList = kehoachNormalizeBoPhanList($db->query("SELECT DISTINCT bophansh FROM thietbihckd_iso WHERE bophansh != '' ORDER BY bophansh")->fetchAll(PDO::FETCH_COLUMN));

// Set title for header
$title = ($teamMode ? 'Kế hoạch kiểm định của Đội - Năm ' : 'Danh mục thiết bị, mẫu chuẩn/vật chuẩn yêu cầu hiệu chuẩn/kiểm định, kiểm tra - Năm ') . $nam;
$thongkeBophan = $teamScope !== null ? implode('+', $teamScope) : '';
$exportBophansh = $teamScope !== null ? (count($teamScope) > 1 ? '__dvl_tonghop__' : $teamScope[0]) : $bophansh;
require_once __DIR__ . '/views/layouts/header.php';
?>

<style>
    h1 { color: #333; margin-bottom: 20px; font-size: 24px; }
        .alert { padding: 12px; margin-bottom: 20px; border-radius: 4px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .filters { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        .filters input, .filters select { padding: 8px; border: 1px solid #ddd; border-radius: 4px; }
        .filters button { padding: 8px 16px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer; }
        .filters button:hover { background: #0056b3; }
        .table-wrapper { margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; font-size: 13px; word-wrap: break-word; white-space: normal; }
        th { background: #4CAF50; color: white; position: sticky; top: 0; z-index: 10; }
        .month-cell { text-align: center; width: auto; cursor: pointer; user-select: none; position: relative; }
        .month-header { text-align: center; background: #2196F3; width: auto; }
        .month-selected { background: #2196F3 !important; }
        .month-selected-dot2 { background: #FF9800 !important; }
        .month-inspected { background: #d4edda !important; border: 2px solid #28a745 !important; }
        .month-cell .check-mark { 
            position: absolute; 
            top: 2px; 
            right: 2px; 
            color: #28a745; 
            font-size: 14px; 
            font-weight: bold; 
            pointer-events: none;
        }
        .month-cell .prev-mark {
            position: absolute;
            bottom: 1px;
            left: 3px;
            color: #7b1fa2;
            font-size: 12px;
            line-height: 1;
            text-shadow: 0 0 2px #fff, 0 0 2px #fff;
            pointer-events: none;
        }
        .month-cell input[type="checkbox"] { opacity: 0; position: absolute; pointer-events: none; }
        .row-checkbox { cursor: pointer; width: 18px; height: 18px; }
        #selectAllCheckbox { cursor: pointer; width: 18px; height: 18px; }
        .btn-files {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 34px;
            padding: 0;
            border: 1px solid #bfdbfe;
            border-radius: 8px;
            background: linear-gradient(135deg, #eff6ff, #dbeafe);
            color: #2563eb;
            font-size: 17px;
            cursor: pointer;
            transition: background .2s, border-color .2s, box-shadow .2s, transform .2s;
        }
        .btn-files:hover {
            background: linear-gradient(135deg, #dbeafe, #bfdbfe);
            border-color: #60a5fa;
            box-shadow: 0 2px 6px rgba(37, 99, 235, .2);
            transform: translateY(-1px);
        }
        .btn-files:focus-visible {
            outline: 3px solid rgba(59, 130, 246, .35);
            outline-offset: 2px;
        }
        .btn-files .file-count {
            position: absolute;
            top: -7px;
            right: -7px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 18px;
            height: 18px;
            padding: 0 4px;
            border: 2px solid #fff;
            border-radius: 999px;
            background: #f59e0b;
            color: #fff;
            font-size: 10px;
            font-weight: 700;
            line-height: 1;
            box-sizing: content-box;
        }
        input[type="text"].small { width: 150px; padding: 4px; font-size: 12px; white-space: nowrap; }
        .month-tooltip {
            position: fixed;
            background: #333;
            color: white;
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 12px;
            z-index: 10000;
            pointer-events: none;
            white-space: nowrap;
            box-shadow: 0 2px 8px rgba(0,0,0,0.3);
        }
        .btn-save-single { 
            padding: 6px 12px; 
            background: #28a745; 
            color: white; 
            border: none; 
            border-radius: 4px; 
            cursor: pointer; 
            font-size: 16px;
            transition: background 0.3s;
        }
        .btn-save-single:hover { background: #218838; }
        .btn-save-single:disabled { background: #6c757d; cursor: not-allowed; }
        input[type="text"].small { width: 100%; max-width: 180px; padding: 4px; font-size: 12px; box-sizing: border-box; }
        td:has(input.small) { white-space: nowrap; }
        .btn-save { padding: 8px 16px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: bold; position: sticky; bottom: 20px; z-index: 100; box-shadow: 0 4px 8px rgba(0,0,0,0.2); }
        .btn-save:hover { background: #218838; }
        .back-link { display: inline-block; margin-bottom: 15px; color: #007bff; text-decoration: none; }
        .back-link:hover { text-decoration: underline; }
        tr:nth-child(even) { background: #f9f9f9; }
        tr:hover { background: #f0f0f0; }
        .selected { background: #e3f2fd !important; }
        .action-buttons { margin-top: 20px; display: flex; gap: 10px; position: sticky; bottom: 10px; z-index: 100; background: white; padding: 10px 15px; border-radius: 6px; box-shadow: 0 -2px 10px rgba(0,0,0,0.1); }
        .checkbox-label { display: flex; align-items: center; gap: 5px; margin-bottom: 15px; }
</style>

<div class="bg-white rounded-lg shadow-md p-6 mb-6">
    <div class="flex items-center justify-between mb-4">
        <?php if ($teamMode): ?>
        <span></span>
        <?php else: ?>
        <a href="/iso2/thietbihckd.php" class="back-link">← Quay lại danh sách thiết bị</a>
        <?php endif; ?>
        <a href="/iso2/kehoach_thietbi_2026_thongke.php?nam=<?= $nam ?><?= $thongkeBophan !== '' ? '&bophan=' . urlencode($thongkeBophan) : '' ?>" 
           class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded flex items-center gap-2 text-sm" 
           style="text-decoration: none;">
            <i class="fas fa-chart-bar"></i> Xem thống kê
        </a>
    </div>
    
    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px;">
        <?php $teamLabel = $teamScope === null ? '' : (in_array('DVLTH', $teamScope, true) ? 'ĐVLTH' : implode('/', $teamScope)); ?>
        <h1 class="text-2xl font-bold" style="margin:0;">📅 <?= $teamMode ? 'Kế hoạch Kiểm định của Đội' . ($teamLabel !== '' ? ' (' . htmlspecialchars($teamLabel) . ')' : '') : 'Kế hoạch Kiểm định Thiết bị' ?> Năm <?= $nam ?></h1>
        <div style="display:flex; align-items:center; gap:10px;">
            <?php if ($canEditYears): ?>
            <button type="button" onclick="openCreateYearModal()"
                style="padding:8px 18px; border:none; border-radius:6px; cursor:pointer; font-size:14px; font-weight:bold; background:#2196F3; color:white;">
                ➕ Tạo dữ liệu năm mới
            </button>
            <?php endif; ?>
            <?php if ($teamMode): ?>
            <span style="padding:8px 18px; border-radius:6px; font-size:14px; font-weight:bold; background:<?= $isLocked ? '#dc3545' : '#28a745' ?>; color:white;">
                <?= $isLocked ? '🔒 Năm ' . $nam . ' đã khóa — chỉ xem' : '🔓 Năm ' . $nam . ' đang mở' ?>
            </span>
            <?php else: ?>
            <button id="lockBtn" onclick="handleLockToggle()"
                style="padding:8px 18px; border:none; border-radius:6px; cursor:pointer; font-size:14px; font-weight:bold;
                background:<?= $isLocked ? '#dc3545' : '#28a745' ?>; color:white;">
                <?= $isLocked ? '🔒 Năm ' . $nam . ' đang khóa — Nhấn để mở khóa' : '🔓 Năm ' . $nam . ' đang mở — Nhấn để khóa' ?>
            </button>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($teamMode && !$planYears): ?>
    <div style="background:#fff3cd; border:1px solid #ffc107; padding:8px 14px; border-radius:6px; margin-bottom:12px; color:#856404; font-weight:bold;">
        Quản trị viên chưa tạo kế hoạch cho năm nào nên chưa thể lập kế hoạch.
    </div>
    <?php endif; ?>
    <?php if ($isLocked): ?>
    <div style="background:#fff3cd; border:1px solid #ffc107; padding:8px 14px; border-radius:6px; margin-bottom:12px; color:#856404; font-weight:bold;">
        🔒 Kế hoạch năm <?= $nam ?> đang bị khóa. Không thể chỉnh sửa kế hoạch năm này.
    </div>
    <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success">✓ <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error">✗ <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <!-- Bộ lọc -->
        <form method="GET" class="filters">
            <?php
            $yearOptions = array_unique(array_merge($planYears, [$nam]));
            rsort($yearOptions);
            ?>
            <select name="nam" onchange="this.form.submit()" title="Năm kế hoạch" style="font-weight: bold;">
                <?php foreach ($yearOptions as $y): ?>
                    <option value="<?= $y ?>" <?= $y === $nam ? 'selected' : '' ?>><?= file_exists(__DIR__ . '/kehoach_' . $y . '_lock.flag') ? '🔒 ' : '' ?>Năm <?= $y ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="search" placeholder="Tìm thiết bị, ký/mã hiệu, số máy, chủ sở hữu..." value="<?= htmlspecialchars($search) ?>">
            
            <select name="loaitb" onchange="this.form.submit()">
                <option value="">-- Tất cả loại TB --</option>
                <?php if (!$teamMode): ?>
                <option value="1-5" <?= $loaitb === '1-5' ? 'selected' : '' ?>>Loại 1, 2, 3, 4, 5</option>
                <?php endif; ?>
                <?php foreach ($loaiTBList as $loai): ?>
                    <option value="<?= htmlspecialchars($loai) ?>" <?= $loaitb === $loai ? 'selected' : '' ?>>
                        <?= htmlspecialchars(loaiThietBiLabel($loai, $loaiTBOptions)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <?php if ($teamScope === null): ?>
            <select name="bophansh" onchange="this.form.submit()">
                <option value="">-- Tất cả bộ phận --</option>
                <option value="__xdt_xck__" <?= $bophansh === '__xdt_xck__' ? 'selected' : '' ?>>XDT+XCK</option>
                <?php foreach ($boPhanList as $bp): ?>
                    <option value="<?= htmlspecialchars($bp) ?>" <?= $bophansh === $bp ? 'selected' : '' ?>>
                        <?= htmlspecialchars($bp) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            
            <select name="kehoach" onchange="this.form.submit()">
                <option value="">-- Tình trạng kế hoạch --</option>
                <option value="co" <?= $kehoachFilter === 'co' ? 'selected' : '' ?>>Đã có kế hoạch</option>
                <option value="chua" <?= $kehoachFilter === 'chua' ? 'selected' : '' ?>>Chưa có kế hoạch</option>
                <option value="co_chua_th" <?= $kehoachFilter === 'co_chua_th' ? 'selected' : '' ?>>Đã có kế hoạch và chưa thực hiện</option>
            </select>

            <?php if (!$teamMode): ?>
            <select name="hoso" onchange="this.form.submit()">
                <option value="">-- Tất cả hồ sơ --</option>
                <option value="co" <?= $hosoFilter === 'co' ? 'selected' : '' ?>>Có hồ sơ (&gt;0)</option>
                <option value="chua" <?= $hosoFilter === 'chua' ? 'selected' : '' ?>>Không có hồ sơ (0)</option>
            </select>
            <?php endif; ?>

            <select name="sort" onchange="this.form.submit()">
                <?php if (!$teamMode): ?>
                <option value="default" <?= $sortOrder === 'default' ? 'selected' : '' ?>>Sắp xếp: Mặc định</option>
                <option value="doith" <?= $sortOrder === 'doith' ? 'selected' : '' ?>>Sắp xếp: Đội TH</option>
                <option value="mavattu" <?= $sortOrder === 'mavattu' ? 'selected' : '' ?>>Sắp xếp: Mã vật tư (thứ tự khi import)</option>
                <?php else: ?>
                <option value="default" <?= $sortOrder === 'default' ? 'selected' : '' ?>>Mặc định</option>
                <?php endif; ?>
                <option value="quarter" <?= $sortOrder === 'quarter' ? 'selected' : '' ?>><?= $teamMode ? 'Quý tăng dần' : 'Sắp xếp: Thứ tự quý tăng dần' ?></option>
            </select>
            
            <button type="submit">Lọc</button>
            <a href="<?= $selfScript ?>?nam=<?= $nam ?>" style="padding: 8px 16px; background: #6c757d; color: white; text-decoration: none; border-radius: 4px;">Reset</a>
            <?php if ($teamMode): ?>
            <button type="button" disabled aria-disabled="true" title="Tạm thời đã vô hiệu hóa"
                    style="padding: 8px 16px; background: #6c757d; color: white; border: none; border-radius: 4px; margin-left: auto; opacity: 0.5; cursor: not-allowed;">
                📊 Xuất Excel
            </button>
            <?php else: ?>
            <a href="export_kehoach_2026_excel.php?<?= http_build_query(['nam' => $nam, 'search' => $search, 'loaitb' => $loaitb, 'bophansh' => $exportBophansh, 'kehoach' => $kehoachFilter, 'sort' => $sortOrder]) ?>" 
               style="padding: 8px 16px; background: #28a745; color: white; text-decoration: none; border-radius: 4px; margin-left: auto;">
                📊 Xuất Excel
            </a>
            <?php endif; ?>
            <a href="export_kehoach_2026_word.php?<?= http_build_query(['doi' => $teamMode ? 1 : 0, 'nam' => $nam, 'search' => $search, 'loaitb' => $loaitb, 'bophansh' => $exportBophansh, 'kehoach' => $kehoachFilter, 'sort' => $sortOrder]) ?>" 
               style="padding: 8px 16px; background: #007bff; color: white; text-decoration: none; border-radius: 4px;">
                📝 Xuất Word
            </a>
            <button type="button" disabled title="Chức năng in PDF tạm thời không khả dụng"
                    style="padding: 8px 16px; background: #6c757d; color: white; border: none; border-radius: 4px; opacity: 0.5; cursor: not-allowed;">
                🖨️ In PDF
            </button>
        </form>
        
        <!-- Chú thích màu sắc -->
        <div style="margin: 15px 0; padding: 12px; background: #f8f9fa; border-radius: 4px; border-left: 4px solid #007bff;">
            <strong style="display: block; margin-bottom: 8px;">📌 Chú thích:</strong>
            <div style="display: flex; gap: 20px; flex-wrap: wrap; font-size: 13px;">
                <div style="display: flex; align-items: center; gap: 5px;">
                    <span style="display: inline-block; width: 20px; height: 20px; background: #d4edda; border: 2px solid #28a745;"></span>
                    <span>Tháng đã kiểm định</span>
                </div>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <span style="color: #28a745; font-size: 20px; font-weight: bold;">✓</span>
                    <span>Thiết bị đã kiểm định trong năm <?= $nam ?></span>
                </div>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <span style="display: inline-block; width: 20px; height: 20px; background: #2196F3;"></span>
                    <span>Tháng đã lập kế hoạch</span>
                </div>
                <?php if ($teamMode): ?>
                <div style="display: flex; align-items: center; gap: 5px;">
                    <span style="color: #7b1fa2; font-size: 18px;">◆</span>
                    <span>Tháng đã kiểm định năm <?= $nam - 1 ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($canAddDevice && !$isLocked): ?>
        <div style="margin: 15px 0;">
            <button type="button" onclick="openAddDeviceModal()"
                style="padding:8px 18px; border:none; border-radius:6px; cursor:pointer; font-size:14px; font-weight:bold; background:#ff9800; color:white;">
                ➕ Thêm thiết bị
            </button>
        </div>
        <?php endif; ?>

        <!-- Bulk action button -->
        <?php if (!$teamMode): ?>
        <div id="bulkActionBar" style="margin: 15px 0; display: <?= $isLocked ? 'none' : 'flex' ?>; align-items: center; gap: 10px;">
            <button type="button" 
                    id="bulkDeleteBtn" 
                    onclick="bulkDeleteEquipmentPlans()" 
                    style="padding: 8px 16px; background: #dc3545; color: white; border: none; border-radius: 4px; cursor: pointer; display: none;">
                🗑️ Xóa đã chọn (<span id="selectedCount">0</span>)
            </button>
            <button type="button" 
                    onclick="selectAllCheckboxes()" 
                    style="padding: 8px 16px; background: #6c757d; color: white; border: none; border-radius: 4px; cursor: pointer;">
                ☑️ Chọn tất cả
            </button>
            <button type="button" 
                    onclick="deselectAllCheckboxes()" 
                    style="padding: 8px 16px; background: #6c757d; color: white; border: none; border-radius: 4px; cursor: pointer;">
                ☐ Bỏ chọn tất cả
            </button>
        </div>
        <?php endif; ?>
        
        <!-- Form nhập kế hoạch -->
        <form method="POST">
            <input type="hidden" name="nam" value="<?= $nam ?>">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <?php if (!$teamMode): ?>
                            <th rowspan="2" style="width: 2%; <?= $isLocked ? 'display:none;' : '' ?>" id="thCheckboxCol">
                                <input type="checkbox" 
                                       id="selectAllCheckbox" 
                                       onchange="toggleSelectAll(this)"
                                       title="Chọn/Bỏ chọn tất cả">
                            </th>
                            <?php endif; ?>
                            <th rowspan="2" style="width: 3%;">STT</th>
                            <th rowspan="2" style="width: 10%;">Loại thiết bị</th>
                            <th rowspan="2" style="width: 15%;">Tên thiết bị, mẫu chuẩn/Vật chuẩn</th>
                            <th rowspan="2" style="width: 8%;">Ký/Mã hiệu</th>
                            <th rowspan="2" style="width: 8%;">Số máy</th>
                            <th rowspan="2" style="width: 10%;">Nước/Hãng SX</th>
                            <th rowspan="2" style="width: 12%;">Nơi thực hiện</th>
                            <th colspan="12" style="width: 30%;">Tháng</th>
                            <th rowspan="2" style="width: 6%;">Chủ sở hữu</th>
                            <th rowspan="2" style="width: 5%;">Đã KĐ</th>
                            <th rowspan="2" style="width: 5%;">Hồ sơ</th>
                            <th rowspan="2" style="width: 5%; display: none;">Lưu</th>
                            <th rowspan="2" style="width: 8%; <?= $isLocked ? 'display:none;' : '' ?>" id="thDeleteCol">Thao tác</th>
                        </tr>
                        <tr>
                            <?php for ($i = 1; $i <= 12; $i++): ?>
                                <th class="month-header"><?= $i ?></th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($thietbiList)): ?>
                            <tr>
                                <td colspan="<?= $isLocked ? 22 : ($teamMode ? 23 : 24) ?>" style="text-align: center; padding: 20px;">
                                    Không có thiết bị nào. Vui lòng thêm thiết bị vào hệ thống trước.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php 
                            $displaySTT = 1;
                            foreach ($thietbiList as $tb): 
                                $plannedMonths = $tb['planned_months'] ? explode(',', $tb['planned_months']) : [];
                                $plannedMonthsDot2 = $tb['planned_months_dot2'] ? explode(',', $tb['planned_months_dot2']) : [];
                                $inspectedMonths = $tb['inspected_months'] ? explode(',', $tb['inspected_months']) : [];
                                $hasInspection = (int)($tb['inspection_count'] ?? 0) > 0;
                            ?>
                            <tr>
                                <?php if (!$teamMode): ?>
                                <td style="text-align: center; <?= $isLocked ? 'display:none;' : '' ?>" class="td-checkbox-col">
                                    <input type="checkbox" 
                                           class="row-checkbox" 
                                           data-stt="<?= (int)$tb['stt'] ?>"
                                           data-ten="<?= htmlspecialchars($tb['tenthietbi']) ?>"
                                           onchange="updateBulkDeleteButton()">
                                </td>
                                <?php endif; ?>
                                <td><?= $displaySTT++ ?></td>
                                <td><?= htmlspecialchars(loaiThietBiLabel($tb['loaitb'] ?? '', $loaiTBOptions)) ?></td>
                                <td><a href="/iso2/bangcanhbao.php?action=formhoso&mavattu=<?= urlencode($tb['mavattu'] ?? '') ?>&stt=<?= (int)$tb['stt'] ?>" target="_blank" style="color:#1565c0;text-decoration:none;" onmouseover="this.style.textDecoration='underline'" onmouseout="this.style.textDecoration='none"><?= htmlspecialchars($tb['tenthietbi']) ?></a></td>
                                <td><?= htmlspecialchars($tb['tenviettat'] ?? '') ?></td>
                                <td><?= htmlspecialchars($tb['somay'] ?? '') ?></td>
                                <td><?= htmlspecialchars($tb['hangsx'] ?? '') ?></td>
                                <td>
                                    <input type="text" 
                                           name="donvi_thuchien[<?= (int)$tb['stt'] ?>]" 
                                           class="small" 
                                           placeholder="Nơi thực hiện"
                                           value="<?= htmlspecialchars($tb['donvi_thuchien'] ?? '') ?>">
                                </td>
                                <?php for ($month = 1; $month <= 12; $month++): 
                                    $isInspected = in_array((string)$month, $inspectedMonths);
                                    $cellClass = $isInspected ? 'month-cell month-inspected' : 'month-cell';
                                    $wasInspectedPrev = isset($prevInspected[(int)$tb['stt']][$month]);
                                    $cellTitle = [];
                                    if ($isInspected) $cellTitle[] = 'Đã kiểm định tháng ' . $month;
                                    if ($wasInspectedPrev) $cellTitle[] = 'Đã kiểm định tháng ' . $month . ' năm ' . ($nam - 1);
                                ?>
                                    <td class="<?= $cellClass ?>" <?= $cellTitle ? 'title="' . htmlspecialchars(implode(' | ', $cellTitle)) . '"' : '' ?>>
                                        <input type="checkbox" 
                                               name="thietbi[<?= (int)$tb['stt'] ?>][]" 
                                               value="<?= $month ?>"
                                               data-row="<?= (int)$tb['stt'] ?>"
                                               <?= in_array((string)$month, $plannedMonths) || in_array((string)$month, $plannedMonthsDot2) ? 'checked' : '' ?>
                                               <?= $isLocked ? 'disabled' : '' ?>>
                                        <?= $isInspected ? '<span class="check-mark">✓</span>' : '' ?>
                                        <?= $wasInspectedPrev ? '<span class="prev-mark">◆</span>' : '' ?>
                                    </td>
                                <?php endfor; ?>
                                <td>
                                    <input type="text" 
                                           name="chusohuu[<?= (int)$tb['stt'] ?>]" 
                                           class="small" 
                                           placeholder="Chủ sở hữu"
                                           value="<?= htmlspecialchars($tb['chusohuu'] ?? '') ?>">
                                </td>
                                <td style="text-align: center;">
                                    <?php if ($hasInspection): ?>
                                        <span style="font-size: 20px; color: #28a745;" 
                                              title="Đã kiểm định <?= count($inspectedMonths) ?> lần trong năm <?= $nam ?> (tháng: <?= implode(', ', $inspectedMonths) ?>)">
                                            ✓
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <?php $fileCount = count(kehoachListFiles((int)$tb['stt'])); ?>
                                    <button type="button"
                                            class="btn-files"
                                            data-stt="<?= (int)$tb['stt'] ?>"
                                            data-ten="<?= htmlspecialchars($tb['tenthietbi']) ?>"
                                            onclick="openFilesModal(this)"
                                            aria-label="Mở hồ sơ đính kèm, <?= $fileCount ?> tệp"
                                            title="Hồ sơ đính kèm (ảnh, PDF)">
                                        <i class="fas fa-folder-open" aria-hidden="true"></i>
                                        <span class="file-count" aria-hidden="true"><?= $fileCount ?></span>
                                    </button>
                                </td>
                                <td style="text-align: center; display: none;">
                                    <button type="button" 
                                            class="btn-save-single" 
                                            data-stt="<?= (int)$tb['stt'] ?>"
                                            onclick="saveSingleEquipment(this)">
                                        💾
                                    </button>
                                </td>
                                <td style="text-align: center; <?= $isLocked ? 'display:none;' : '' ?>" class="td-delete-col">
                                    <div style="display:flex; gap:5px; justify-content:center; align-items:center;">
                                        <?php if ($canEditDevice): ?>
                                        <button type="button"
                                                class="btn-edit-device"
                                                data-stt="<?= (int)$tb['stt'] ?>"
                                                data-ten="<?= htmlspecialchars((string)($tb['tenthietbi'] ?? '')) ?>"
                                                data-kyhieu="<?= htmlspecialchars((string)($tb['tenviettat'] ?? '')) ?>"
                                                data-somay="<?= htmlspecialchars((string)($tb['somay'] ?? '')) ?>"
                                                data-mavattu="<?= htmlspecialchars((string)($tb['mavattu'] ?? '')) ?>"
                                                data-hangsx="<?= htmlspecialchars((string)($tb['hangsx'] ?? '')) ?>"
                                                data-loaitb="<?= htmlspecialchars((string)($tb['loaitb'] ?? '')) ?>"
                                                data-bophansh="<?= htmlspecialchars((string)($tb['bophansh'] ?? '')) ?>"
                                                data-chusohuu="<?= htmlspecialchars((string)($tb['chusohuu'] ?? '')) ?>"
                                                onclick="editDevice(this)"
                                                title="Sửa thiết bị"
                                                style="border:none; background:#17a2b8; color:white; border-radius:4px; cursor:pointer; padding:5px 7px;">
                                            <i class="fas fa-edit" aria-hidden="true"></i>
                                        </button>
                                        <?php endif; ?>
                                        <?php if ($canAddDevice): ?>
                                        <button type="button"
                                                class="btn-copy-device"
                                                data-ten="<?= htmlspecialchars((string)($tb['tenthietbi'] ?? '')) ?>"
                                                data-kyhieu="<?= htmlspecialchars((string)($tb['tenviettat'] ?? '')) ?>"
                                                data-mavattu="<?= htmlspecialchars((string)($tb['mavattu'] ?? '')) ?>"
                                                data-hangsx="<?= htmlspecialchars((string)($tb['hangsx'] ?? '')) ?>"
                                                data-loaitb="<?= htmlspecialchars((string)($tb['loaitb'] ?? '')) ?>"
                                                data-bophansh="<?= htmlspecialchars((string)($tb['bophansh'] ?? '')) ?>"
                                                data-chusohuu="<?= htmlspecialchars((string)($tb['chusohuu'] ?? '')) ?>"
                                                onclick="copyDevice(this)"
                                                title="Copy thiết bị"
                                                style="border:none; background:#6c757d; color:white; border-radius:4px; cursor:pointer; padding:5px 7px;">
                                            <i class="fas fa-copy" aria-hidden="true"></i>
                                        </button>
                                        <?php endif; ?>
                                        <button type="button"
                                                class="btn-delete"
                                                data-stt="<?= (int)$tb['stt'] ?>"
                                                data-ten="<?= htmlspecialchars($tb['tenthietbi']) ?>"
                                                onclick="deleteEquipmentPlan(this)"
                                                title="Xóa kế hoạch của thiết bị này"
                                                style="border:none; background:#dc3545; color:white; border-radius:4px; cursor:pointer; padding:5px 7px;">
                                            <i class="fas fa-trash" aria-hidden="true"></i>
                                        </button>
                                        <?php if ($teamMode): ?>
                                        <button type="button"
                                                data-stt="<?= (int)$tb['stt'] ?>"
                                                data-ten="<?= htmlspecialchars((string)$tb['tenthietbi'], ENT_QUOTES, 'UTF-8') ?>"
                                                onclick="deleteTeamDevice(this)"
                                                title="Xóa thiết bị khỏi danh mục"
                                                aria-label="Xóa thiết bị khỏi danh mục"
                                                style="border:none; background:#991b1b; color:white; border-radius:4px; cursor:pointer; padding:5px 7px;">
                                            <i class="fas fa-times-circle" aria-hidden="true"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="action-buttons">
                <button type="submit" name="save_plan" class="btn-save" id="btnSavePlan" <?= $isLocked ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : '' ?>>💾 Lưu</button>
                <a href="<?= $selfScript ?>?<?= htmlspecialchars(http_build_query(['nam' => $nam] + array_intersect_key($_GET, array_flip(['search', 'loaitb', 'bophansh', 'kehoach', 'hoso', 'sort', 'page'])))) ?>" style="padding: 8px 16px; background: #6c757d; color: white; text-decoration: none; border-radius: 4px; font-size: 14px;">Hủy</a>
            </div>
        </form>
        
        <div style="margin-top: 20px; padding: 15px; background: #e7f3fe; border-left: 4px solid #2196F3;">
            <strong>Tổng số thiết bị: <?= $totalRecords ?></strong>
            <?php if ($search === '' && $totalPages > 1): ?>
                (Hiển thị: <?= count($thietbiList) ?> - Trang <?= $page ?>/<?= $totalPages ?>)
            <?php else: ?>
                (Hiển thị: <?= count($thietbiList) ?>)
            <?php endif; ?>
        </div>

        <!-- Thống kê theo bộ lọc hiện tại -->
        <div style="margin-top: 20px; padding: 15px; background: #f8f9fa; border-radius: 4px; border-left: 4px solid #4CAF50;">
            <strong style="display: block; margin-bottom: 10px;">📊 Thống kê (theo bộ lọc hiện tại)</strong>
            <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 12px;">
                <?php
                $statCards = [
                    ['Tổng số thiết bị', $stats['total'], '#007bff'],
                    ['Đã có kế hoạch', $stats['planned'], '#2196F3'],
                    ['Chưa có kế hoạch', $stats['not_planned'], '#6c757d'],
                    ['Đã kiểm định', $stats['inspected'], '#28a745'],
                    ['Có kế hoạch, chưa thực hiện', $stats['planned_not_inspected'], '#FF9800'],
                ];
                foreach ($statCards as [$label, $value, $color]): ?>
                    <div style="min-width: 150px; padding: 10px 14px; background: #fff; border: 1px solid #ddd; border-top: 3px solid <?= $color ?>; border-radius: 4px;">
                        <div style="font-size: 12px; color: #666;"><?= $label ?></div>
                        <div style="font-size: 22px; font-weight: bold; color: <?= $color ?>;"><?= $value ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php
            $progressBars = [
                ['Đã thực hiện so với tổng số thiết bị', $pctOfTotal, $stats['inspected'], $stats['total'], '#28a745'],
                ['Đã thực hiện so với số thiết bị có kế hoạch', $pctOfPlanned, $stats['planned_inspected'], $stats['planned'], '#2196F3'],
            ];
            foreach ($progressBars as [$label, $pct, $done, $of, $color]): ?>
                <div style="margin-top: 8px;">
                    <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 3px;">
                        <span><?= $label ?>: <?= $done ?>/<?= $of ?></span>
                        <strong style="color: <?= $color ?>;"><?= $pct ?>%</strong>
                    </div>
                    <div style="height: 14px; background: #e9ecef; border-radius: 7px; overflow: hidden;">
                        <div style="width: <?= min(100, $pct) ?>%; height: 100%; background: <?= $color ?>;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <?php if ($search === '' && $totalPages > 1): ?>
        <div style="margin-top: 20px; padding: 15px; text-align: center;">
            <div style="display: inline-flex; gap: 5px; align-items: center;">
                <?php if ($page > 1): ?>
                    <a href="?nam=<?= $nam ?>&page=1<?= $loaitb ? '&loaitb='.urlencode($loaitb) : '' ?><?= $bophansh ? '&bophansh='.urlencode($bophansh) : '' ?>&kehoach=<?= urlencode($kehoachFilter) ?><?= $hosoFilter ? '&hoso='.urlencode($hosoFilter) : '' ?><?= $sortOrder !== 'default' ? '&sort='.urlencode($sortOrder) : '' ?>"
                       style="padding: 8px 12px; background: #007bff; color: white; text-decoration: none; border-radius: 4px;">« Đầu</a>
                    <a href="?nam=<?= $nam ?>&page=<?= $page - 1 ?><?= $loaitb ? '&loaitb='.urlencode($loaitb) : '' ?><?= $bophansh ? '&bophansh='.urlencode($bophansh) : '' ?>&kehoach=<?= urlencode($kehoachFilter) ?><?= $hosoFilter ? '&hoso='.urlencode($hosoFilter) : '' ?><?= $sortOrder !== 'default' ? '&sort='.urlencode($sortOrder) : '' ?>"
                       style="padding: 8px 12px; background: #007bff; color: white; text-decoration: none; border-radius: 4px;">‹ Trước</a>
                <?php endif; ?>
                
                <span style="padding: 8px 16px; background: #e9ecef; border-radius: 4px; font-weight: bold;">
                    Trang <?= $page ?> / <?= $totalPages ?>
                </span>
                
                <?php if ($page < $totalPages): ?>
                    <a href="?nam=<?= $nam ?>&page=<?= $page + 1 ?><?= $loaitb ? '&loaitb='.urlencode($loaitb) : '' ?><?= $bophansh ? '&bophansh='.urlencode($bophansh) : '' ?>&kehoach=<?= urlencode($kehoachFilter) ?><?= $hosoFilter ? '&hoso='.urlencode($hosoFilter) : '' ?><?= $sortOrder !== 'default' ? '&sort='.urlencode($sortOrder) : '' ?>"
                       style="padding: 8px 12px; background: #007bff; color: white; text-decoration: none; border-radius: 4px;">Sau ›</a>
                    <a href="?nam=<?= $nam ?>&page=<?= $totalPages ?><?= $loaitb ? '&loaitb='.urlencode($loaitb) : '' ?><?= $bophansh ? '&bophansh='.urlencode($bophansh) : '' ?>&kehoach=<?= urlencode($kehoachFilter) ?><?= $hosoFilter ? '&hoso='.urlencode($hosoFilter) : '' ?><?= $sortOrder !== 'default' ? '&sort='.urlencode($sortOrder) : '' ?>"
                       style="padding: 8px 12px; background: #007bff; color: white; text-decoration: none; border-radius: 4px;">Cuối »</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <div id="filesModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:10000; align-items:center; justify-content:center;">
        <div style="background:#fff; border-radius:8px; padding:20px; width:640px; max-width:95vw; max-height:90vh; overflow:auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                <h3 style="margin:0; font-size:16px;">📎 Hồ sơ KDHC<?= KEHOACH_NAM ?>: <span id="filesModalTitle"></span></h3>
                <button type="button" onclick="closeFilesModal()" style="border:none; background:none; font-size:22px; cursor:pointer;">×</button>
            </div>
            <div id="filesUploadBox" style="margin-bottom:12px; <?= !$canUploadFiles ? 'display:none;' : '' ?>">
                <input type="file" id="filesInput" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/*,application/pdf">
                <button type="button" onclick="uploadFiles()" style="padding:6px 14px; background:#28a745; color:#fff; border:none; border-radius:4px; cursor:pointer;">⬆ Tải lên</button>
                <div style="font-size:12px; color:#666; margin-top:4px;">Ảnh (jpg, png, gif, webp) hoặc PDF, tối đa 20MB/file. Ảnh tự giảm cạnh dài tối đa 1920 px, không phóng to; JPEG/WebP nén chất lượng 85%, PNG/GIF giữ định dạng (GIF lưu ảnh tĩnh). PDF giữ nguyên.</div>
            </div>
            <div id="filesList"></div>
        </div>
    </div>

    <script>
        const FILES_LOCKED = <?= ($isLocked || $teamMode) ? 'true' : 'false' ?>;
        const PAGE_NAM = <?= $nam ?>;
        let currentFilesStt = null;
        let currentFilesBtn = null;

        function filesRequest(formData) {
            formData.append('nam', PAGE_NAM);
            return fetch(window.location.pathname, { method: 'POST', body: formData }).then(r => r.text().then(text => {
                try {
                    return JSON.parse(text);
                } catch (e) {
                    throw new Error('Máy chủ trả về lỗi (HTTP ' + r.status + ')');
                }
            }));
        }

        function openFilesModal(btn) {
            currentFilesBtn = btn;
            currentFilesStt = btn.getAttribute('data-stt');
            document.getElementById('filesModalTitle').textContent = btn.getAttribute('data-ten');
            document.getElementById('filesInput').value = '';
            document.getElementById('filesList').textContent = 'Đang tải...';
            document.getElementById('filesModal').style.display = 'flex';
            const fd = new FormData();
            fd.append('ajax_file_action', 'list');
            fd.append('stt', currentFilesStt);
            filesRequest(fd).then(d => renderFiles(d.files || []))
                .catch(() => { document.getElementById('filesList').textContent = 'Lỗi tải danh sách file'; });
        }

        function closeFilesModal() {
            document.getElementById('filesModal').style.display = 'none';
        }

        function renderFiles(files) {
            const box = document.getElementById('filesList');
            box.textContent = '';
            if (currentFilesBtn) {
                currentFilesBtn.querySelector('.file-count').textContent = files.length;
                currentFilesBtn.setAttribute('aria-label', `Mở hồ sơ đính kèm, ${files.length} tệp`);
            }
            if (!files.length) {
                box.textContent = 'Chưa có file nào.';
                return;
            }
            files.forEach(f => {
                const row = document.createElement('div');
                row.style.cssText = 'display:flex; align-items:center; gap:10px; padding:6px 0; border-bottom:1px solid #eee;';
                const link = document.createElement('a');
                link.href = f.url;
                link.target = '_blank';
                link.style.cssText = 'display:flex; align-items:center; gap:8px; flex:1; text-decoration:none; color:#1565c0; word-break:break-all;';
                if (f.is_pdf) {
                    link.append('📄 ' + f.original);
                } else {
                    const img = document.createElement('img');
                    img.src = f.url;
                    img.style.cssText = 'width:48px; height:48px; object-fit:cover; border:1px solid #ddd;';
                    link.append(img, f.original);
                }
                row.appendChild(link);
                if (!FILES_LOCKED) {
                    const del = document.createElement('button');
                    del.type = 'button';
                    del.textContent = '🗑️';
                    del.style.cssText = 'border:none; background:none; cursor:pointer;';
                    del.onclick = () => deleteFile(f.name, f.original);
                    row.appendChild(del);
                }
                box.appendChild(row);
            });
        }

        // Tải từng file riêng để không vượt post_max_size của máy chủ khi chọn nhiều ảnh lớn
        async function uploadFiles() {
            const input = document.getElementById('filesInput');
            if (!input.files.length) {
                alert('Vui lòng chọn file!');
                return;
            }
            const files = Array.from(input.files);
            let saved = 0;
            const errors = [];
            for (const f of files) {
                const fd = new FormData();
                fd.append('ajax_file_action', 'upload');
                fd.append('stt', currentFilesStt);
                fd.append('files[]', f);
                try {
                    const d = await filesRequest(fd);
                    if (d.success) saved++;
                    else if (!errors.includes(d.message)) errors.push(d.message || (f.name + ': lỗi tải lên'));
                    if (d.files) renderFiles(d.files);
                } catch (e) {
                    errors.push(f.name + ': ' + e.message);
                }
            }
            if (saved > 0) input.value = '';
            const message = (saved > 0 ? 'Đã tải lên ' + saved + '/' + files.length + ' file' : '')
                + (errors.length ? (saved > 0 ? '. ' : '') + 'Lỗi: ' + errors.join('; ') : '');
            showToast(message, errors.length ? 'error' : 'success');
        }

        function deleteFile(name, original) {
            if (!confirm('Xóa file "' + original + '"?')) return;
            const fd = new FormData();
            fd.append('ajax_file_action', 'delete');
            fd.append('stt', currentFilesStt);
            fd.append('name', name);
            filesRequest(fd).then(d => {
                showToast(d.message, d.success ? 'success' : 'error');
                if (d.files) renderFiles(d.files);
            }).catch(() => showToast('Lỗi xóa file', 'error'));
        }
    </script>

    <script>
        // Save single equipment via AJAX
        function saveSingleEquipment(button) {
            const stt = button.getAttribute('data-stt');
            const row = button.closest('tr');
            const donviInput = row.querySelector('input[name="donvi_thuchien[' + stt + ']"]');
            const chusohuuInput = row.querySelector('input[name="chusohuu[' + stt + ']"]');
            
            // Get all checked months for this equipment
            const checkedMonths = Array.from(row.querySelectorAll('input[name="thietbi[' + stt + '][]"]:checked'))
                .map(cb => parseInt(cb.value))
                .sort((a, b) => a - b);
            
            const donviThuchien = donviInput ? donviInput.value : '';
            const chusohuu = chusohuuInput ? chusohuuInput.value : '';
            const thang1 = checkedMonths[0] || '';
            const thang2 = checkedMonths[1] || '';
            
            // Disable button
            button.disabled = true;
            const originalText = button.innerHTML;
            button.innerHTML = '⏳';
            
            // Send AJAX request
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'ajax_save=1&nam=' + PAGE_NAM + '&stt=' + encodeURIComponent(stt) + 
                      '&thang_thuchien=' + encodeURIComponent(thang1) + 
                      '&thang_dot2=' + encodeURIComponent(thang2) +
                      '&donvi_thuchien=' + encodeURIComponent(donviThuchien) +
                      '&chusohuu=' + encodeURIComponent(chusohuu)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show success message
                    button.innerHTML = '✓';
                    button.style.background = '#28a745';
                    setTimeout(() => {
                        button.innerHTML = originalText;
                        button.disabled = false;
                    }, 1500);
                    
                    // Optional: Show toast notification
                    showToast(data.message, 'success');
                } else {
                    button.innerHTML = '✗';
                    button.style.background = '#dc3545';
                    alert('Lỗi: ' + data.message);
                    setTimeout(() => {
                        button.innerHTML = originalText;
                        button.disabled = false;
                        button.style.background = '#28a745';
                    }, 2000);
                }
            })
            .catch(error => {
                button.innerHTML = '✗';
                button.style.background = '#dc3545';
                alert('Lỗi kết nối: ' + error);
                setTimeout(() => {
                    button.innerHTML = originalText;
                    button.disabled = false;
                    button.style.background = '#28a745';
                }, 2000);
            });
        }
        
        <?php if ($teamMode): ?>
        async function deleteTeamDevice(button) {
            if (!confirm('Xóa thiết bị "' + button.dataset.ten + '" khỏi danh mục và xóa các kế hoạch liên quan? Thao tác không thể hoàn tác.')) return;
            const data = new FormData();
            data.set('ajax_delete_device', '1');
            data.set('nam', PAGE_NAM);
            data.set('stt', button.dataset.stt);
            data.set('csrf', <?= json_encode($deleteDeviceCsrf) ?>);
            button.disabled = true;
            try {
                const response = await fetch(window.location.pathname, { method: 'POST', body: data });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Không thể xóa thiết bị.');
                alert(result.message);
                window.location.reload();
            } catch (error) {
                alert(error.message);
                button.disabled = false;
            }
        }
        <?php endif; ?>
        // Delete equipment plan via AJAX
        function deleteEquipmentPlan(button) {
            const stt = button.getAttribute('data-stt');
            const tenThietBi = button.getAttribute('data-ten');
            
            // Confirm before delete
            if (!confirm(`Bạn có chắc chắn muốn xóa kế hoạch của thiết bị "${tenThietBi}"?\n\nThao tác này không thể hoàn tác!`)) {
                return;
            }
            
            // Disable button
            button.disabled = true;
            const originalText = button.innerHTML;
            button.innerHTML = '⏳';
            
            // Send AJAX request
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'ajax_delete=1&nam=' + PAGE_NAM + '&stt=' + encodeURIComponent(stt)
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.text().then(text => {
                    if (!text) {
                        throw new Error('Empty response from server');
                    }
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        console.error('Response text:', text);
                        throw new Error('Invalid JSON: ' + text.substring(0, 100));
                    }
                });
            })
            .then(data => {
                if (data.success) {
                    // Show success message
                    showToast(data.message, 'success');
                    
                    // Clear all checkboxes in this row
                    const row = button.closest('tr');
                    const checkboxes = row.querySelectorAll('input[type="checkbox"]');
                    checkboxes.forEach(cb => {
                        cb.checked = false;
                        const cell = cb.closest('td');
                        cell.classList.remove('month-selected', 'month-selected-dot2');
                    });
                    
                    // Reset button
                    button.innerHTML = originalText;
                    button.disabled = false;
                    
                    // Optional: Reload page after 1 second to refresh data
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    button.innerHTML = '✗';
                    button.style.background = '#dc3545';
                    alert('Lỗi: ' + data.message);
                    setTimeout(() => {
                        button.innerHTML = originalText;
                        button.disabled = false;
                        button.style.background = '';
                    }, 2000);
                }
            })
            .catch(error => {
                button.innerHTML = '✗';
                button.style.background = '#dc3545';
                alert('Lỗi kết nối: ' + error);
                setTimeout(() => {
                    button.innerHTML = originalText;
                    button.disabled = false;
                    button.style.background = '';
                }, 2000);
            });
        }
        
        // Toggle select all from header checkbox
        function toggleSelectAll(headerCheckbox) {
            const checkboxes = document.querySelectorAll('.row-checkbox');
            checkboxes.forEach(cb => cb.checked = headerCheckbox.checked);
            updateBulkDeleteButton();
        }
        
        // Select all checkboxes
        function selectAllCheckboxes() {
            const checkboxes = document.querySelectorAll('.row-checkbox');
            const headerCheckbox = document.getElementById('selectAllCheckbox');
            checkboxes.forEach(cb => cb.checked = true);
            if (headerCheckbox) headerCheckbox.checked = true;
            updateBulkDeleteButton();
        }
        
        // Deselect all checkboxes
        function deselectAllCheckboxes() {
            const checkboxes = document.querySelectorAll('.row-checkbox');
            const headerCheckbox = document.getElementById('selectAllCheckbox');
            checkboxes.forEach(cb => cb.checked = false);
            if (headerCheckbox) headerCheckbox.checked = false;
            updateBulkDeleteButton();
        }
        
        // Update bulk delete button visibility and count
        function updateBulkDeleteButton() {
            const allCheckboxes = document.querySelectorAll('.row-checkbox');
            const checkedCheckboxes = document.querySelectorAll('.row-checkbox:checked');
            const count = checkedCheckboxes.length;
            const bulkBtn = document.getElementById('bulkDeleteBtn');
            const countSpan = document.getElementById('selectedCount');
            const headerCheckbox = document.getElementById('selectAllCheckbox');
            
            // Update header checkbox state
            if (headerCheckbox) {
                if (count === 0) {
                    headerCheckbox.checked = false;
                    headerCheckbox.indeterminate = false;
                } else if (count === allCheckboxes.length) {
                    headerCheckbox.checked = true;
                    headerCheckbox.indeterminate = false;
                } else {
                    headerCheckbox.checked = false;
                    headerCheckbox.indeterminate = true;
                }
            }
            
            // Update bulk delete button
            if (count > 0) {
                bulkBtn.style.display = 'block';
                countSpan.textContent = count;
            } else {
                bulkBtn.style.display = 'none';
            }
        }
        
        // Bulk delete selected equipment plans
        function bulkDeleteEquipmentPlans() {
            const checkboxes = document.querySelectorAll('.row-checkbox:checked');
            
            if (checkboxes.length === 0) {
                alert('Vui lòng chọn ít nhất một thiết bị để xóa');
                return;
            }
            
            // Get device names for confirmation
            const deviceNames = Array.from(checkboxes).map(cb => cb.getAttribute('data-ten'));
            const confirmMsg = `Bạn có chắc chắn muốn xóa kế hoạch của ${checkboxes.length} thiết bị?\n\n` + 
                              deviceNames.slice(0, 5).join('\n') + 
                              (deviceNames.length > 5 ? `\n... và ${deviceNames.length - 5} thiết bị khác` : '') +
                              `\n\nThao tác này không thể hoàn tác!`;
            
            if (!confirm(confirmMsg)) {
                return;
            }
            
            // Get STT list
            const sttList = Array.from(checkboxes).map(cb => cb.getAttribute('data-stt'));
            
            // Disable bulk button
            const bulkBtn = document.getElementById('bulkDeleteBtn');
            const originalText = bulkBtn.innerHTML;
            bulkBtn.disabled = true;
            bulkBtn.innerHTML = '⏳ Đang xóa...';
            
            // Build POST data
            const formData = new URLSearchParams();
            formData.append('ajax_bulk_delete', '1');
            formData.append('nam', PAGE_NAM);
            sttList.forEach(stt => formData.append('stt_list[]', stt));
            
            // Send AJAX request
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: formData.toString()
            })
            .then(response => {
                // Check if response is OK
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                // Check if response has content
                return response.text().then(text => {
                    if (!text) {
                        throw new Error('Empty response from server');
                    }
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        console.error('Response text:', text);
                        throw new Error('Invalid JSON response: ' + text.substring(0, 100));
                    }
                });
            })
            .then(data => {
                if (data.success) {
                    showToast(data.message, 'success');
                    
                    // Clear all checked rows
                    checkboxes.forEach(cb => {
                        const row = cb.closest('tr');
                        const monthCheckboxes = row.querySelectorAll('input[type="checkbox"][name^="thietbi"]');
                        monthCheckboxes.forEach(mcb => {
                            mcb.checked = false;
                            const cell = mcb.closest('td');
                            cell.classList.remove('month-selected', 'month-selected-dot2');
                        });
                        cb.checked = false;
                    });
                    
                    updateBulkDeleteButton();
                    
                    // Reload page after 1.5 seconds
                    setTimeout(() => {
                        window.location.reload();
                    }, 1500);
                } else {
                    bulkBtn.innerHTML = '✗ Lỗi';
                    bulkBtn.style.background = '#dc3545';
                    alert('Lỗi: ' + data.message);
                    setTimeout(() => {
                        bulkBtn.innerHTML = originalText;
                        bulkBtn.disabled = false;
                        bulkBtn.style.background = '';
                    }, 2000);
                }
            })
            .catch(error => {
                bulkBtn.innerHTML = '✗ Lỗi';
                bulkBtn.style.background = '#dc3545';
                alert('Lỗi kết nối: ' + error);
                setTimeout(() => {
                    bulkBtn.innerHTML = originalText;
                    bulkBtn.disabled = false;
                    bulkBtn.style.background = '';
                }, 2000);
            });
        }
        
        // Simple toast notification
        function showToast(message, type = 'success') {
            const toast = document.createElement('div');
            toast.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: ${type === 'success' ? '#28a745' : '#dc3545'};
                color: white;
                padding: 15px 20px;
                border-radius: 4px;
                box-shadow: 0 2px 8px rgba(0,0,0,0.2);
                z-index: 9999;
                animation: slideIn 0.3s ease-out;
            `;
            toast.textContent = message;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideOut 0.3s ease-in';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }
        
        // Allow clicking on cell to select/deselect month
        let lastChecked = {};
        
        // Initialize - highlight already selected cells
        document.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
            if (checkbox.checked) {
                updateCellColor(checkbox);
            }
        });
        
        // Limit to 2 checkboxes per row and color them
        document.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const rowId = this.getAttribute('data-row');
                const rowCheckboxes = document.querySelectorAll(`input[type="checkbox"][data-row="${rowId}"]`);
                const checked = Array.from(rowCheckboxes).filter(cb => cb.checked);
                
                // Limit to 2 selections
                if (checked.length > 2) {
                    this.checked = false;
                    alert('Chỉ được chọn tối đa 2 tháng cho mỗi thiết bị!');
                    return;
                }
                
                // Update colors for all checkboxes in this row
                rowCheckboxes.forEach(cb => updateCellColor(cb));
            });
        });
        
        function updateCellColor(checkbox) {
            const cell = checkbox.closest('td');
            const rowId = checkbox.getAttribute('data-row');
            const rowCheckboxes = document.querySelectorAll(`input[type="checkbox"][data-row="${rowId}"]`);
            const checked = Array.from(rowCheckboxes).filter(cb => cb.checked).sort((a, b) => parseInt(a.value) - parseInt(b.value));
            
            // Remove all color classes first
            cell.classList.remove('month-selected', 'month-selected-dot2');
            
            if (checkbox.checked) {
                // First month (smallest) = green, second month = orange
                if (checked.length === 1) {
                    cell.classList.add('month-selected');
                } else if (checked.length === 2) {
                    if (checkbox === checked[0]) {
                        cell.classList.add('month-selected');
                    } else {
                        cell.classList.add('month-selected-dot2');
                    }
                }
            }
        }
        
        // Handle cell clicks
        document.querySelectorAll('.month-cell').forEach(cell => {
            // Add tooltip on hover/click
            cell.addEventListener('mouseenter', function(e) {
                const checkbox = this.querySelector('input[type="checkbox"]');
                if (!checkbox) return;
                
                const monthValue = checkbox.value;
                const monthNames = ['', 'Tháng 1', 'Tháng 2', 'Tháng 3', 'Tháng 4', 'Tháng 5', 'Tháng 6', 
                                    'Tháng 7', 'Tháng 8', 'Tháng 9', 'Tháng 10', 'Tháng 11', 'Tháng 12'];
                
                const tooltip = document.createElement('div');
                tooltip.className = 'month-tooltip';
                tooltip.textContent = monthNames[monthValue] || 'Tháng ' + monthValue;
                tooltip.id = 'month-tooltip-' + monthValue;
                document.body.appendChild(tooltip);
                
                // Position tooltip near cursor
                const rect = this.getBoundingClientRect();
                tooltip.style.left = (rect.left + rect.width / 2 - tooltip.offsetWidth / 2) + 'px';
                tooltip.style.top = (rect.top - tooltip.offsetHeight - 8) + 'px';
            });
            
            cell.addEventListener('mouseleave', function() {
                const tooltips = document.querySelectorAll('.month-tooltip');
                tooltips.forEach(t => t.remove());
            });
            
            cell.addEventListener('click', function() {
                const checkbox = this.querySelector('input[type="checkbox"]');
                if (!checkbox) return;
                
                // Toggle checkbox
                checkbox.checked = !checkbox.checked;
                checkbox.dispatchEvent(new Event('change'));
            });
        });
    </script>

    <!-- Add Device Modal -->
    <?php if ($canAddDevice): ?>
    <?php
    // Danh sách bộ phận lấy từ donvi_iso (như form thêm thiết bị HC/KĐ), bổ sung các bộ phận đang dùng trong thietbihckd_iso
    $addDeviceBoPhan = [];
    foreach ($db->query("SELECT madv, tendv FROM donvi_iso WHERE madv != '' AND tendv != '' ORDER BY tendv ASC")->fetchAll(PDO::FETCH_ASSOC) as $dv) {
        $addDeviceBoPhan[trim((string)$dv['madv'])] = trim((string)$dv['madv']) . ' - ' . trim((string)$dv['tendv']);
    }
    foreach ($boPhanList as $bp) {
        $addDeviceBoPhan[trim((string)$bp)] ??= trim((string)$bp);
    }
    // TH và CNC đã gộp vào DVLTH nên không cho chọn; chỉ giữ một cách viết (ưu tiên ĐVLTH)
    foreach (array_keys($addDeviceBoPhan) as $code) {
        $upper = strtoupper((string)$code);
        if ($upper === 'TH' || $upper === 'CNC' || ($upper === 'DVLTH' && isset($addDeviceBoPhan['ĐVLTH']))) {
            unset($addDeviceBoPhan[$code]);
        }
    }
    if ($teamScope !== null) {
        $addDeviceBoPhan = array_filter(
            $addDeviceBoPhan,
            static fn($label, $code) => in_array(strtoupper((string)$code), $teamScope, true),
            ARRAY_FILTER_USE_BOTH
        );
        if (!$addDeviceBoPhan) {
            $fallback = in_array('DVLTH', $teamScope, true) ? 'ĐVLTH' : (string)$teamScope[0];
            $addDeviceBoPhan[$fallback] = $fallback;
        }
    }
    $addDeviceDefault = $bophansh !== '' && isset($addDeviceBoPhan[$bophansh]) ? $bophansh : (string)array_key_first($addDeviceBoPhan);
    $addDeviceLoai = [];
    foreach ($loaiTBOptions as $loaiId => $loaiTen) {
        $addDeviceLoai[(string)$loaiId] = $loaiId . ' - ' . $loaiTen;
    }
    foreach ($loaiTBList as $loai) {
        $addDeviceLoai[(string)$loai] ??= (string)$loai;
    }
    $fieldStyle = 'width:100%; padding:7px 10px; border:1px solid #ccc; border-radius:5px; font-size:14px; box-sizing:border-box;';
    ?>
    <div id="addDeviceModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">
        <div style="background:white; padding:24px; border-radius:10px; width:560px; max-width:95vw; max-height:92vh; overflow:auto; box-shadow:0 8px 32px rgba(0,0,0,0.25);">
            <h3 style="margin:0 0 6px 0; color:#333;">➕ Thêm thiết bị vào danh mục</h3>
            <p id="deviceModalDescription" style="margin:0 0 14px 0; color:#666; font-size:13px;">Thiết bị mới được lưu vào danh mục thiết bị HC/KĐ và hiện trong danh sách để lập kế hoạch năm <?= $nam ?>.</p>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px 14px;">
                <div style="grid-column:1 / -1;">
                    <label style="font-size:13px;">Tên thiết bị *</label>
                    <input type="text" id="addDevTen" style="<?= $fieldStyle ?>">
                </div>
                <div>
                    <label style="font-size:13px;">Ký/Mã hiệu</label>
                    <input type="text" id="addDevKyHieu" placeholder="Để trống = số máy" style="<?= $fieldStyle ?>">
                </div>
                <div>
                    <label style="font-size:13px;">Số máy <span id="addDevSoMayMark">*</span></label>
                    <input type="text" id="addDevSoMay" style="<?= $fieldStyle ?>">
                </div>
                <div>
                    <label style="font-size:13px;">Mã vật tư</label>
                    <input type="text" id="addDevMaVatTu" placeholder="Để trống = số máy" style="<?= $fieldStyle ?>">
                </div>
                <div>
                    <label style="font-size:13px;">Nước/Hãng SX</label>
                    <input type="text" id="addDevHangSx" style="<?= $fieldStyle ?>">
                </div>
                <div>
                    <label style="font-size:13px;">Loại TB</label>
                    <select id="addDevLoai" style="<?= $fieldStyle ?>">
                        <?php foreach ($addDeviceLoai as $loaiId => $loaiLabel): ?>
                            <option value="<?= htmlspecialchars((string)$loaiId) ?>" <?= (string)$loaiId === '1' ? 'selected' : '' ?>><?= htmlspecialchars($loaiLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size:13px;">Bộ phận sử dụng *</label>
                    <select id="addDevBoPhan" style="<?= $fieldStyle ?>">
                        <?php foreach ($addDeviceBoPhan as $code => $label): ?>
                            <option value="<?= htmlspecialchars((string)$code) ?>" <?= (string)$code === $addDeviceDefault ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="grid-column:1 / -1;">
                    <label style="font-size:13px;">Chủ sở hữu</label>
                    <input type="text" id="addDevChuSoHuu" placeholder="Để trống = bộ phận sử dụng" style="<?= $fieldStyle ?>">
                </div>
            </div>
            <div id="addDeviceError" style="color:#dc3545; font-size:13px; margin-top:10px; display:none;"></div>
            <div style="display:flex; gap:10px; margin-top:16px; justify-content:flex-end;">
                <button type="button" onclick="closeAddDeviceModal()" style="padding:7px 16px; background:#6c757d; color:white; border:none; border-radius:5px; cursor:pointer;">Hủy</button>
                <button type="button" id="addDeviceSubmit" onclick="submitAddDevice()" style="padding:7px 16px; background:#ff9800; color:white; border:none; border-radius:5px; cursor:pointer; font-weight:bold;">Thêm thiết bị</button>
            </div>
        </div>
    </div>

    <script>
    let addDeviceMode = 'add';
    let addDeviceStt = 0;
    const SERIAL_OPTIONAL_ON_TEAM_PAGE = <?= $teamMode ? 'true' : 'false' ?>;

    const isSerialOptional = () => SERIAL_OPTIONAL_ON_TEAM_PAGE;
    const updateSerialMark = () => { document.getElementById('addDevSoMayMark').hidden = isSerialOptional(); };

    function openAddDeviceModal() {
        addDeviceMode = 'add';
        addDeviceStt = 0;
        updateSerialMark();
        document.getElementById('addDeviceError').style.display = 'none';
        document.querySelector('#addDeviceModal h3').textContent = '➕ Thêm thiết bị vào danh mục';
        document.getElementById('deviceModalDescription').textContent = 'Thiết bị mới được lưu vào danh mục thiết bị HC/KĐ và hiện trong danh sách để lập kế hoạch năm <?= $nam ?>.';
        document.getElementById('addDeviceSubmit').textContent = 'Thêm thiết bị';
        document.getElementById('addDeviceModal').style.display = 'flex';
        document.getElementById('addDevTen').focus();
    }

    // Mở form thêm thiết bị với thông tin copy từ dòng được chọn.
    function copyDevice(btn) {
        const d = btn.dataset;
        addDeviceMode = 'copy';
        addDeviceStt = 0;
        updateSerialMark();
        const setSelect = (id, val) => {
            const sel = document.getElementById(id);
            if (val && Array.from(sel.options).some(o => o.value === val)) sel.value = val;
        };
        document.getElementById('addDevTen').value = d.ten || '';
        document.getElementById('addDevKyHieu').value = d.kyhieu || '';
        document.getElementById('addDevSoMay').value = '';
        document.getElementById('addDevMaVatTu').value = d.mavattu || '';
        document.getElementById('addDevHangSx').value = d.hangsx || '';
        document.getElementById('addDevChuSoHuu').value = d.chusohuu || '';
        setSelect('addDevLoai', d.loaitb);
        setSelect('addDevBoPhan', d.bophansh);
        document.getElementById('addDeviceError').style.display = 'none';
        document.querySelector('#addDeviceModal h3').textContent = '📋 Copy thiết bị';
        document.getElementById('deviceModalDescription').textContent = 'Số máy có thể thay đổi để tạo một thiết bị mới; thông tin còn lại được sao chép từ thiết bị gốc.';
        document.getElementById('addDeviceSubmit').textContent = 'Tạo thiết bị copy';
        document.getElementById('addDeviceModal').style.display = 'flex';
        document.getElementById('addDevSoMay').focus();
    }

    function editDevice(btn) {
        const d = btn.dataset;
        addDeviceMode = 'edit';
        addDeviceStt = parseInt(d.stt, 10) || 0;
        updateSerialMark();
        const setSelect = (id, val) => {
            const sel = document.getElementById(id);
            if (val && Array.from(sel.options).some(o => o.value === val)) sel.value = val;
        };
        document.getElementById('addDevTen').value = d.ten || '';
        document.getElementById('addDevKyHieu').value = d.kyhieu || '';
        document.getElementById('addDevSoMay').value = d.somay || '';
        document.getElementById('addDevMaVatTu').value = d.mavattu || '';
        document.getElementById('addDevHangSx').value = d.hangsx || '';
        document.getElementById('addDevChuSoHuu').value = d.chusohuu || '';
        setSelect('addDevLoai', d.loaitb);
        setSelect('addDevBoPhan', d.bophansh);
        document.getElementById('addDeviceError').style.display = 'none';
        document.querySelector('#addDeviceModal h3').textContent = '✏️ Sửa thông tin thiết bị';
        document.getElementById('deviceModalDescription').textContent = 'Thay đổi sẽ được cập nhật vào danh mục thiết bị và đồng bộ sang các dòng kế hoạch liên quan.';
        document.getElementById('addDeviceSubmit').textContent = 'Lưu thay đổi';
        document.getElementById('addDeviceModal').style.display = 'flex';
        document.getElementById('addDevTen').focus();
    }

    function closeAddDeviceModal() {
        document.getElementById('addDeviceModal').style.display = 'none';
        addDeviceMode = 'add';
        addDeviceStt = 0;
        ['addDevTen', 'addDevKyHieu', 'addDevSoMay', 'addDevMaVatTu', 'addDevHangSx', 'addDevChuSoHuu'].forEach(id => { document.getElementById(id).value = ''; });
    }

    function submitAddDevice() {
        const value = id => document.getElementById(id).value.trim();
        const errEl = document.getElementById('addDeviceError');
        const btn = document.getElementById('addDeviceSubmit');
        errEl.style.display = 'none';
        if (!value('addDevTen') || (!isSerialOptional() && !value('addDevSoMay')) || !value('addDevBoPhan')) {
            errEl.textContent = isSerialOptional()
                ? 'Tên thiết bị và bộ phận sử dụng không được để trống.'
                : 'Tên thiết bị, số máy và bộ phận sử dụng không được để trống.';
            errEl.style.display = 'block';
            return;
        }

        const isEditing = addDeviceMode === 'edit';
        const fd = new FormData();
        fd.append(isEditing ? 'ajax_edit_device' : 'ajax_add_device', '1');
        fd.append('nam', PAGE_NAM);
        if (isEditing) fd.append('stt', String(addDeviceStt));
        fd.append('tenthietbi', value('addDevTen'));
        fd.append('tenviettat', value('addDevKyHieu'));
        fd.append('somay', value('addDevSoMay'));
        fd.append('mavattu', value('addDevMaVatTu'));
        fd.append('hangsx', value('addDevHangSx'));
        fd.append('loaitb', value('addDevLoai'));
        fd.append('bophansh', value('addDevBoPhan'));
        fd.append('chusohuu', value('addDevChuSoHuu'));
        btn.disabled = true;
        fetch(window.location.pathname, { method: 'POST', body: fd })
            .then(r => r.text().then(text => {
                try { return JSON.parse(text); } catch (e) { throw new Error('Máy chủ trả về lỗi (HTTP ' + r.status + ')'); }
            }))
            .then(data => {
                if (data.success) {
                    if (isEditing) {
                        window.location.reload();
                    } else {
                        window.location.href = window.location.pathname + '?nam=' + PAGE_NAM + '&kehoach=&search=' + encodeURIComponent(data.somay || value('addDevTen'));
                    }
                } else {
                    errEl.textContent = data.message || 'Lỗi không xác định';
                    errEl.style.display = 'block';
                }
            })
            .catch(e => {
                errEl.textContent = e.message || 'Lỗi kết nối!';
                errEl.style.display = 'block';
            })
            .finally(() => { btn.disabled = false; });
    }
    </script>
    <?php endif; ?>

    <!-- Create Year Modal -->
    <?php $latestYear = max($yearOptions); ?>
    <div id="createYearModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">
        <div style="background:white; padding:28px; border-radius:10px; width:460px; max-width:95vw; box-shadow:0 8px 32px rgba(0,0,0,0.25);">
            <h3 style="margin:0 0 12px 0; color:#333;">➕ Tạo dữ liệu năm mới</h3>
            <p style="margin:0 0 14px 0; color:#666; font-size:13px; line-height:1.5;">
                Sao chép tháng kế hoạch và nơi thực hiện của năm nguồn sang năm mới. Thiết bị không có kế hoạch ở năm nguồn
                nhưng có kiểm định trong năm đó sẽ lấy tháng đã kiểm định (tối đa 2 tháng đầu) làm kế hoạch.
                Thiết bị đã có kế hoạch ở năm mới được giữ nguyên.
            </p>
            <label style="display:block; font-size:13px; margin-bottom:4px;">Sao chép từ năm</label>
            <select id="createYearSource" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:5px; margin-bottom:12px;">
                <?php foreach ($yearOptions as $y): ?>
                    <option value="<?= $y ?>" <?= $y === $latestYear ? 'selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select>
            <label style="display:block; font-size:13px; margin-bottom:4px;">Tạo cho năm</label>
            <input type="number" id="createYearTarget" min="<?= KEHOACH_NAM_MIN ?>" max="<?= KEHOACH_NAM_MAX ?>" value="<?= min($latestYear + 1, KEHOACH_NAM_MAX) ?>"
                style="width:100%; padding:8px; border:1px solid #ccc; border-radius:5px; box-sizing:border-box;">
            <div id="createYearError" style="color:#dc3545; font-size:13px; margin-top:8px; display:none;"></div>
            <div style="display:flex; gap:10px; margin-top:16px; justify-content:flex-end;">
                <button type="button" onclick="closeCreateYearModal()" style="padding:7px 16px; background:#6c757d; color:white; border:none; border-radius:5px; cursor:pointer;">Hủy</button>
                <button type="button" id="createYearSubmit" onclick="submitCreateYear()" style="padding:7px 16px; background:#2196F3; color:white; border:none; border-radius:5px; cursor:pointer; font-weight:bold;">Tạo dữ liệu</button>
            </div>
        </div>
    </div>

    <script>
    function openCreateYearModal() {
        document.getElementById('createYearError').style.display = 'none';
        document.getElementById('createYearModal').style.display = 'flex';
    }

    function closeCreateYearModal() {
        document.getElementById('createYearModal').style.display = 'none';
    }

    function submitCreateYear() {
        const source = document.getElementById('createYearSource').value;
        const target = document.getElementById('createYearTarget').value;
        const errEl = document.getElementById('createYearError');
        const btn = document.getElementById('createYearSubmit');
        errEl.style.display = 'none';
        if (!/^\d{4}$/.test(target) || target === source) {
            errEl.textContent = 'Năm mới phải gồm 4 chữ số và khác năm nguồn.';
            errEl.style.display = 'block';
            return;
        }
        if (!confirm('Tạo dữ liệu kế hoạch năm ' + target + ' từ năm ' + source + '?')) return;

        const fd = new FormData();
        fd.append('ajax_create_year', '1');
        fd.append('source_year', source);
        fd.append('target_year', target);
        btn.disabled = true;
        fetch(window.location.pathname, { method: 'POST', body: fd })
            .then(r => r.text().then(text => {
                try { return JSON.parse(text); } catch (e) { throw new Error('Máy chủ trả về lỗi (HTTP ' + r.status + ')'); }
            }))
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    window.location.href = window.location.pathname + '?nam=' + encodeURIComponent(data.year);
                } else {
                    errEl.textContent = data.message || 'Lỗi không xác định';
                    errEl.style.display = 'block';
                }
            })
            .catch(e => {
                errEl.textContent = e.message || 'Lỗi kết nối!';
                errEl.style.display = 'block';
            })
            .finally(() => { btn.disabled = false; });
    }
    </script>

    <!-- Lock/Unlock Modal -->
    <div id="unlockModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">
        <div style="background:white; padding:28px; border-radius:10px; min-width:320px; box-shadow:0 8px 32px rgba(0,0,0,0.25);">
            <h3 style="margin:0 0 16px 0; color:#333;">🔓 Mở khóa kế hoạch năm <?= $nam ?></h3>
            <p style="margin:0 0 12px 0; color:#666; font-size:14px;">Nhập mật khẩu để mở khóa chỉnh sửa:</p>
            <input type="password" id="unlockPasswordInput" placeholder="Mật khẩu..."
                style="width:100%; padding:8px 10px; border:1px solid #ccc; border-radius:5px; font-size:14px; box-sizing:border-box;"
                onkeydown="if(event.key==='Enter') submitUnlock()">
            <div id="unlockError" style="color:#dc3545; font-size:13px; margin-top:6px; display:none;"></div>
            <div style="display:flex; gap:10px; margin-top:16px; justify-content:flex-end;">
                <button onclick="closeUnlockModal()" style="padding:7px 16px; background:#6c757d; color:white; border:none; border-radius:5px; cursor:pointer;">Hủy</button>
                <button onclick="submitUnlock()" style="padding:7px 16px; background:#28a745; color:white; border:none; border-radius:5px; cursor:pointer; font-weight:bold;">Mở khóa</button>
            </div>
        </div>
    </div>

    <script>
    const PAGE_IS_LOCKED = <?= $isLocked ? 'true' : 'false' ?>;

    function handleLockToggle() {
        if (PAGE_IS_LOCKED) {
            // Mở modal nhập password
            document.getElementById('unlockModal').style.display = 'flex';
            setTimeout(() => document.getElementById('unlockPasswordInput').focus(), 50);
        } else {
            // Khóa ngay không cần password
            if (!confirm('Bạn có chắc muốn khóa kế hoạch năm ' + PAGE_NAM + '? Người dùng sẽ không thể chỉnh sửa kế hoạch năm này.')) return;
            toggleLock('lock', '');
        }
    }

    function closeUnlockModal() {
        document.getElementById('unlockModal').style.display = 'none';
        document.getElementById('unlockPasswordInput').value = '';
        document.getElementById('unlockError').style.display = 'none';
    }

    function submitUnlock() {
        const pw = document.getElementById('unlockPasswordInput').value;
        toggleLock('unlock', pw);
    }

    function toggleLock(action, password) {
        const fd = new FormData();
        fd.append('ajax_toggle_lock', '1');
        fd.append('nam', PAGE_NAM);
        fd.append('lock_action', action);
        fd.append('password', password);

        fetch(window.location.pathname + window.location.search, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    const errEl = document.getElementById('unlockError');
                    errEl.textContent = data.message || 'Lỗi không xác định';
                    errEl.style.display = 'block';
                }
            })
            .catch(() => alert('Lỗi kết nối!'));
    }
    </script>
</div>

<?php require_once __DIR__ . '/views/layouts/footer.php'; ?>
