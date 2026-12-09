<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

/**
 * Model: HoMay (danh mục họ máy, bảng homay_iso: id, ten_homay, donvi).
 * donvi là mã đơn vị (donvi_iso.madv); thietbi_iso.homay lưu tên họ máy của thiết bị thuộc đơn vị đó.
 */
class HoMay extends BaseModel
{
    private ?bool $autoId = null;

    public function __construct()
    {
        parent::__construct('homay_iso');
        $this->primaryKey = 'id';
    }

    /**
     * @param string[]|null $scope danh sách donvi được xem, null = tất cả
     */
    private function buildWhere(?array $scope, string $search, string $donvi, array &$params): string
    {
        $conditions = [];
        if ($scope !== null) {
            $in = [];
            foreach (array_values($scope) as $i => $unit) {
                $in[] = ':scope' . $i;
                $params[':scope' . $i] = $unit;
            }
            $conditions[] = $in ? 'TRIM(donvi) IN (' . implode(',', $in) . ')' : '1 = 0';
        }
        if ($search !== '') {
            $conditions[] = 'ten_homay LIKE :search';
            $params[':search'] = '%' . $search . '%';
        }
        if ($donvi !== '') {
            $conditions[] = 'TRIM(donvi) = :donvi';
            $params[':donvi'] = $donvi;
        }
        return $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
    }

    public function search(?array $scope, string $search, string $donvi, int $limit, int $offset): array
    {
        $params = [];
        $where = $this->buildWhere($scope, $search, $donvi, $params);
        $sql = "SELECT h.*, (SELECT COUNT(*) FROM thietbi_iso t WHERE t.homay = h.ten_homay AND TRIM(t.madv) = TRIM(h.donvi)) AS so_thietbi
                FROM (SELECT * FROM {$this->table} $where) h
                ORDER BY h.donvi ASC, h.ten_homay ASC, h.id ASC
                LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset;
        return $this->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countSearch(?array $scope, string $search, string $donvi): int
    {
        $params = [];
        return $this->count($this->buildWhere($scope, $search, $donvi, $params), $params);
    }

    public function exists(string $ten, string $donvi, int $excludeId = 0): bool
    {
        $stmt = $this->query(
            "SELECT COUNT(*) FROM {$this->table} WHERE ten_homay = :ten AND TRIM(donvi) = :donvi AND id <> :id",
            [':ten' => $ten, ':donvi' => $donvi, ':id' => $excludeId]
        );
        return (int)$stmt->fetchColumn() > 0;
    }

    public function deviceCount(string $ten, string $donvi): int
    {
        $stmt = $this->query(
            'SELECT COUNT(*) FROM thietbi_iso WHERE homay = :ten AND TRIM(madv) = :donvi',
            [':ten' => $ten, ':donvi' => trim($donvi)]
        );
        return (int)$stmt->fetchColumn();
    }

    /** Đổi tên họ máy ở các thiết bị của đơn vị; trả về số thiết bị được cập nhật. */
    public function renameOnDevices(string $oldName, string $newName, string $donvi): int
    {
        return $this->query(
            'UPDATE thietbi_iso SET homay = :new WHERE homay = :old AND TRIM(madv) = :donvi',
            [':new' => $newName, ':old' => $oldName, ':donvi' => trim($donvi)]
        )->rowCount();
    }

    public function maxLength(string $column): int
    {
        $stmt = $this->query(
            'SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->table, $column]
        );
        return (int)($stmt->fetchColumn() ?: 0);
    }

    /** Thêm họ máy; tự cấp id nếu cột id không AUTO_INCREMENT. */
    public function add(string $ten, string $donvi): int
    {
        if ($this->autoId === null) {
            $stmt = $this->query(
                'SELECT EXTRA FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$this->table, 'id']
            );
            $this->autoId = stripos((string)$stmt->fetchColumn(), 'auto_increment') !== false;
        }
        $data = ['ten_homay' => $ten, 'donvi' => $donvi];
        if (!$this->autoId) {
            $data = ['id' => (int)$this->query("SELECT COALESCE(MAX(id), 0) + 1 FROM {$this->table}")->fetchColumn()] + $data;
        }
        $insertId = (int)$this->create($data);
        return $this->autoId ? $insertId : (int)$data['id'];
    }

    /** Các donvi đang có trong họ máy, dùng khi không có trong donvi_iso. */
    public function distinctUnits(): array
    {
        return $this->query("SELECT DISTINCT TRIM(donvi) FROM {$this->table} WHERE TRIM(donvi) <> '' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    }
}
