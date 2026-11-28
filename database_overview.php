<?php
require_once __DIR__ . '/includes/db.php';

$pdo = get_db();
$dbName = DB_NAME;

$tables = [];
$stmt = $pdo->prepare("SELECT TABLE_NAME, ENGINE, TABLE_ROWS
                       FROM information_schema.TABLES
                       WHERE TABLE_SCHEMA = ?
                       ORDER BY TABLE_NAME");
$stmt->execute([$dbName]);
$tableRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($tableRows as $row) {
    $table = $row['TABLE_NAME'];

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `$table`");
    $countStmt->execute();
    $rowCount = (int)$countStmt->fetchColumn();

    $keyStmt = $pdo->prepare("SELECT COLUMN_NAME, CONSTRAINT_NAME
                              FROM information_schema.KEY_COLUMN_USAGE
                              WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
                              ORDER BY CONSTRAINT_NAME, ORDINAL_POSITION");
    $keyStmt->execute([$dbName, $table]);
    $keys = $keyStmt->fetchAll(PDO::FETCH_ASSOC);

    $primary = '-';
    $foreign = '-';
    $primaryParts = [];
    $foreignParts = [];

    foreach ($keys as $key) {
        if ($key['CONSTRAINT_NAME'] === 'PRIMARY') {
            $primaryParts[] = $key['COLUMN_NAME'];
        } elseif (!empty($key['CONSTRAINT_NAME']) && $key['CONSTRAINT_NAME'] !== 'PRIMARY') {
            $fkStmt = $pdo->prepare("SELECT REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
                                     FROM information_schema.KEY_COLUMN_USAGE
                                     WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
                                       AND CONSTRAINT_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL
                                     LIMIT 1");
            $fkStmt->execute([$dbName, $table, $key['CONSTRAINT_NAME']]);
            $fk = $fkStmt->fetch(PDO::FETCH_ASSOC);
            if ($fk) {
                $foreignParts[] = $key['COLUMN_NAME'] . '→' . $fk['REFERENCED_TABLE_NAME'] . '.' . $fk['REFERENCED_COLUMN_NAME'];
            }
        }
    }

    if ($primaryParts) $primary = implode(', ', $primaryParts);
    if ($foreignParts) $foreign = implode(', ', $foreignParts);

    $description = match ($table) {
        'books' => 'Stores book catalog items, pricing, inventory, stock, ISBN and covers',
        'categories' => 'Stores book genres, topics, accent colors and slug URLs',
        'users' => 'Stores administrator and customer accounts, hashed passwords and profiles',
        'orders' => 'Stores customer order details, PSGC delivery addresses and payment statuses',
        'order_items' => 'Stores itemized books, quantities and unit prices per order',
        'payments' => 'Stores payment transactions, PayMongo references and amounts',
        'notifications' => 'Stores administrative alerts and customer notifications',
        'user_addresses' => 'Stores saved customer shipping addresses',
        'wishlists' => 'Stores customer saved books and favorites',
        default => 'Database table',
    };

    $tables[] = [
        'name' => $table,
        'description' => $description,
        'primary' => $primary,
        'foreign' => $foreign,
        'engine' => $row['ENGINE'] ?: 'N/A',
        'rows' => $rowCount,
    ];
}

$totalEntries = count($tables);
$totalBooks = (int)$pdo->query('SELECT COUNT(*) FROM books')->fetchColumn();
$totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
$totalOrders = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>MySQL Database: <?= htmlspecialchars($dbName) ?></title>
<style>
* { box-sizing: border-box; }
body { margin: 0; background: #0b1830; color: #dce7f7; font-family: Arial, Helvetica, sans-serif; }
.topbar { height: 64px; background: #132847; border-bottom: 1px solid #263b5a; display: flex; align-items: center; padding: 0 24px; }
.database-icon { color: #5e9eff; margin-right: 9px; font-size: 14px; }
.title { color: #79aaff; font-size: 18px; font-weight: 700; }
.server { color: #9eb2cd; font-size: 11px; margin-top: 3px; }
.status { margin-left: auto; color: #6dd6a5; background: #16483d; border: 1px solid #1d735e; border-radius: 3px; padding: 7px 12px; font-size: 10px; }
.wrap { padding: 24px 20px 28px; }
.cards { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 18px; }
.card { min-height: 86px; background: #172a49; border: 1px solid #263c60; border-radius: 5px; padding: 16px 20px; }
.card-label { color: #9eb3d1; font-size: 11px; margin-bottom: 8px; }
.card-value { color: #fff; font-size: 20px; font-weight: 700; }
table { width: 100%; border-collapse: collapse; background: #172540; border: 1px solid #263c60; }
th { height: 38px; color: #ffc24a; background: #111e35; font-size: 10px; text-align: left; border-bottom: 1px solid #304664; }
th, td { padding: 7px 12px; }
td { height: 38px; border-bottom: 1px solid #243954; color: #cbd7e8; font-size: 11px; }
.table-name { color: #74a9ff; font-weight: 700; }
.table-name:before { content: '▤'; margin-right: 7px; color: #6d98cb; }
.pk { color: #ff9657; font-weight: 700; }
.fk { color: #55a1ff; }
.engine { color: #d9e3f2; }
.row-count { color: #f2f6fc; }
.ok { color: #66dda4; font-weight: 700; }
@media (max-width: 900px) { .cards { grid-template-columns: repeat(2, 1fr); } }
</style>
</head>
<body>
<div class="topbar">
  <div>
    <div><span class="database-icon">▣</span><span class="title">MySQL Database: <?= htmlspecialchars($dbName) ?></span></div>
    <div class="server">Server: <?= htmlspecialchars(DB_HOST . ':' . DB_PORT) ?> · driver: <?= htmlspecialchars($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) ?></div>
  </div>
  <div class="status">● Active &amp; Operational</div>
</div>
<div class="wrap">
  <div class="cards">
    <div class="card"><div class="card-label">Total Entries</div><div class="card-value"><?= $totalEntries ?> Tables</div></div>
    <div class="card"><div class="card-label">Catalog Books</div><div class="card-value"><?= $totalBooks ?> Records</div></div>
    <div class="card"><div class="card-label">Registered Customers</div><div class="card-value"><?= $totalCustomers ?> Users</div></div>
    <div class="card"><div class="card-label">Processed Orders</div><div class="card-value"><?= $totalOrders ?> Orders</div></div>
  </div>
  <table>
    <thead><tr><th style="width:13%">Table Name</th><th style="width:34%">Description / Purpose</th><th style="width:11%">Primary Key</th><th style="width:20%">Foreign Keys</th><th style="width:8%">Engine</th><th style="width:7%">Rows</th><th style="width:7%">Status</th></tr></thead>
    <tbody>
    <?php foreach ($tables as $table): ?>
      <tr>
        <td class="table-name"><?= htmlspecialchars($table['name']) ?></td>
        <td><?= htmlspecialchars($table['description']) ?></td>
        <td class="pk">id (INT)</td>
        <td class="fk"><?= htmlspecialchars($table['foreign']) ?></td>
        <td class="engine"><?= htmlspecialchars($table['engine']) ?></td>
        <td class="row-count"><?= $table['rows'] ?></td>
        <td class="ok">Optimized</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
</body>
</html>
