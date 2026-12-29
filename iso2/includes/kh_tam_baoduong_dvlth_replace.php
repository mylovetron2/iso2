<?php
declare(strict_types=1);

require_once __DIR__ . '/kh_tam_baoduong.php';

/** Snapshot all BDDK ĐVLTH 2027 versions and rows to detect changes after preview. */
function khTamBdDvlthReplacementSnapshot(PDO $db, bool $lock = false): array
{
    $forUpdate = $lock && $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $files = $db->query("SELECT * FROM kh_tam_file WHERE loai = 'BDDK' AND nam = 2027 AND don_vi = 'ĐVLTH' ORDER BY id" . $forUpdate)
        ->fetchAll(PDO::FETCH_ASSOC);
    $rows = $db->query("SELECT b.* FROM kh_tam_baoduong b JOIN kh_tam_file f ON f.id = b.file_id
        WHERE f.loai = 'BDDK' AND f.nam = 2027 AND f.don_vi = 'ĐVLTH' ORDER BY b.id" . $forUpdate)
        ->fetchAll(PDO::FETCH_ASSOC);
    $unexpected = $db->query("SELECT h.id FROM kh_tam_hieuchuan h JOIN kh_tam_file f ON f.id = h.file_id
        WHERE f.loai = 'BDDK' AND f.nam = 2027 AND f.don_vi = 'ĐVLTH' ORDER BY h.id" . $forUpdate)
        ->fetchAll(PDO::FETCH_ASSOC);
    if ($unexpected !== []) {
        throw new RuntimeException('Không thể thay thế: có dữ liệu hiệu chuẩn liên kết bất thường với bản BDDK ĐVLTH.');
    }
    return ['files' => $files, 'row_count' => count($rows),
        'token' => hash('sha256', json_encode([$files, $rows], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))];
}

/** Import the new version and permanently remove old versions in a single transaction. */
function khTamBdDvlthReplace(PDO $db, array $rows, string $nguoi, string $tenFile, string $snapshotToken): int
{
    $db->beginTransaction();
    try {
        $snapshot = khTamBdDvlthReplacementSnapshot($db, true);
        if (!hash_equals($snapshot['token'], $snapshotToken)) {
            throw new RuntimeException('Dữ liệu cũ đã thay đổi sau khi xem trước. Hãy tải file lên và xem trước lại.');
        }
        $version = khTamBdLuu($db, 2027, 'ĐVLTH', $rows, $nguoi, $tenFile);
        $deleteRows = $db->prepare('DELETE FROM kh_tam_baoduong WHERE file_id = ?');
        $deleteFile = $db->prepare("DELETE FROM kh_tam_file WHERE id = ? AND loai = 'BDDK' AND nam = 2027 AND don_vi = 'ĐVLTH'");
        foreach ($snapshot['files'] as $file) {
            $deleteRows->execute([(int)$file['id']]);
            $deleteFile->execute([(int)$file['id']]);
            if ($deleteFile->rowCount() !== 1) {
                throw new RuntimeException('Không xóa được phiên bản cũ; đã hoàn tác thay thế.');
            }
        }
        $db->commit();
        return $version;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
