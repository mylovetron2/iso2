<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

/**
 * Model dùng chung cho các trang quản lý tài sản, cấu hình theo includes/tai_san.php.
 * Tên bảng/cột chỉ lấy từ cấu hình; giá trị người dùng luôn đi qua tham số.
 */
class TaiSanRecord extends BaseModel
{
    private array $entity;

    public function __construct(array $entity)
    {
        parent::__construct($entity['table']);
        $this->entity = $entity;
    }

    private function lookupFields(): array
    {
        $result = [];
        foreach ($this->entity['fields'] as $name => $field) {
            if (isset($field['lookup'])) {
                $result[$name] = $field['lookup'];
            }
        }
        return $result;
    }

    private function labelExpr(array $lookup, string $alias): string
    {
        return isset($lookup['label_sql'])
            ? str_replace('{a}', $alias, $lookup['label_sql'])
            : $alias . '.' . $lookup['label'];
    }

    private function buildQuery(string $search, array $filters): array
    {
        $select = 't.*';
        $joins = '';
        foreach ($this->lookupFields() as $name => $lookup) {
            $alias = 'l_' . $name;
            $joins .= " LEFT JOIN {$lookup['table']} $alias ON $alias.{$lookup['value']} = t.$name";
            $select .= ', ' . $this->labelExpr($lookup, $alias) . " AS `{$name}__label`";
            if (isset($lookup['code'])) {
                $select .= ", $alias.{$lookup['code']} AS `{$name}__code`";
            }
        }

        $where = ['1=1'];
        $params = [];
        if ($search !== '') {
            $likes = [];
            foreach ($this->entity['search'] ?? [] as $column) {
                // "field.col" tìm trong bảng lookup của field, còn lại tìm trong bảng chính
                $likes[] = (str_contains($column, '.') ? 'l_' . $column : 't.' . $column) . ' LIKE ?';
                $params[] = '%' . $search . '%';
            }
            if ($likes) {
                $where[] = '(' . implode(' OR ', $likes) . ')';
            }
        }
        foreach ($filters as $name => $value) {
            $where[] = "t.$name = ?";
            $params[] = $value;
        }

        $from = "{$this->table} t$joins";
        return [$select, $from, implode(' AND ', $where), $params];
    }

    public function getList(string $search, array $filters, int $offset, int $limit): array
    {
        [$select, $from, $where, $params] = $this->buildQuery($search, $filters);
        $order = $this->entity['order'];
        $sql = "SELECT $select FROM $from WHERE $where ORDER BY $order LIMIT $limit OFFSET $offset";
        return $this->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countList(string $search, array $filters): int
    {
        [, $from, $where, $params] = $this->buildQuery($search, $filters);
        return (int)$this->query("SELECT COUNT(*) FROM $from WHERE $where", $params)->fetchColumn();
    }

    /** Dòng khấu hao mới nhất (id lớn nhất) của từng tài sản: [tai_san_id => dòng]. */
    public function latestDepreciation(array $assetIds): array
    {
        $result = [];
        foreach (array_chunk(array_map('intval', $assetIds), 1000) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            $sql = "SELECT k.* FROM khau_hao_tai_san_iso k
                    INNER JOIN (SELECT tai_san_id, MAX(id) AS max_id FROM khau_hao_tai_san_iso WHERE tai_san_id IN ($marks) GROUP BY tai_san_id) m
                        ON m.max_id = k.id";
            foreach ($this->query($sql, $chunk)->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $result[(int)$row['tai_san_id']] = $row;
            }
        }
        return $result;
    }

    /**
     * Số liệu thống kê theo cấu hình 'stats' ([nhãn, biểu thức SQL tổng hợp, kiểu]) trên cùng tập lọc với danh sách.
     *
     * @return array<int, array{label:string, value:float|int, format:string}>
     */
    public function stats(string $search, array $filters): array
    {
        $definitions = $this->entity['stats'] ?? [];
        if (!$definitions) {
            return [];
        }

        [, $from, $where, $params] = $this->buildQuery($search, $filters);
        $columns = [];
        foreach ($definitions as $index => $definition) {
            $columns[] = "{$definition[1]} AS s$index";
        }
        $row = $this->query('SELECT ' . implode(', ', $columns) . " FROM $from WHERE $where", $params)->fetch(PDO::FETCH_ASSOC);

        $result = [];
        foreach ($definitions as $index => $definition) {
            $result[] = ['label' => $definition[0], 'value' => $row["s$index"] + 0, 'format' => $definition[2] ?? 'int'];
        }
        return $result;
    }

    public function isValueTaken(string $field, string $value, ?int $excludeId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE $field = ?";
        $params = [$value];
        if ($excludeId) {
            $sql .= ' AND id != ?';
            $params[] = $excludeId;
        }
        return (int)$this->query($sql, $params)->fetchColumn() > 0;
    }

    public function lookupExists(string $field, int $value): bool
    {
        $lookup = $this->entity['fields'][$field]['lookup'];
        $sql = "SELECT COUNT(*) FROM {$lookup['table']} WHERE {$lookup['value']} = ?";
        return (int)$this->query($sql, [$value])->fetchColumn() > 0;
    }

    /** Danh sách lựa chọn cho select; field dạng cây loại trừ chính nó và các nhánh con. */
    public function lookupOptions(string $field, ?int $excludeId = null): array
    {
        $lookup = $this->entity['fields'][$field]['lookup'];
        $cols = "o.{$lookup['value']} AS v, " . $this->labelExpr($lookup, 'o') . ' AS label';
        $order = 'label';
        if (isset($lookup['code'])) {
            $cols .= ", o.{$lookup['code']} AS code";
            $order = 'code';
        }
        foreach ($lookup['extra'] ?? [] as $extra) {
            $cols .= ", o.$extra AS `x_$extra`";
        }
        $where = isset($lookup['where']) ? str_replace('{a}', 'o', $lookup['where']) : '1=1';

        $rows = $this->query("SELECT $cols FROM {$lookup['table']} o WHERE $where ORDER BY $order")->fetchAll(PDO::FETCH_ASSOC);

        if ($excludeId && !empty($this->entity['fields'][$field]['tree'])) {
            $skip = array_flip($this->descendantIds($excludeId, $field));
            $skip[$excludeId] = true;
            $rows = array_values(array_filter($rows, static fn(array $r): bool => !isset($skip[(int)$r['v']])));
        }
        return $rows;
    }

    /** Id của mọi nhánh con (nhiều cấp) của $id theo cột cha $parentField. */
    public function descendantIds(int $id, string $parentField): array
    {
        $children = [];
        $rows = $this->query("SELECT id, $parentField AS parent_id FROM {$this->table} WHERE $parentField IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $children[(int)$row['parent_id']][] = (int)$row['id'];
        }

        $result = [];
        $queue = [$id];
        while ($queue) {
            $current = array_pop($queue);
            foreach ($children[$current] ?? [] as $child) {
                if (!isset($result[$child])) {
                    $result[$child] = $child;
                    $queue[] = $child;
                }
            }
        }
        return array_values($result);
    }

    /** Các bản ghi đang tham chiếu tới $id: [nhãn => số lượng]. */
    public function references(int $id): array
    {
        $result = [];
        foreach ($this->entity['children'] ?? [] as [$table, $column, $label]) {
            $count = (int)$this->query("SELECT COUNT(*) FROM $table WHERE $column = ?", [$id])->fetchColumn();
            if ($count > 0) {
                $result[$label] = $count;
            }
        }
        return $result;
    }
}
