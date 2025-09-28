<?php
// dashboard.php
require_once 'config.php';

class Dashboard {
    private $mysqlConfig;
    private $postgresConfig;
    
    public function __construct() {
        $this->mysqlConfig = DatabaseConfig::$mysql;
        $this->postgresConfig = DatabaseConfig::$postgres;
    }
    
    public function getPostgresData() {
        try {
            $dsn = "pgsql:host={$this->postgresConfig['host']};port={$this->postgresConfig['port']};dbname={$this->postgresConfig['database']}";
            $pdo = new PDO($dsn, $this->postgresConfig['user'], $this->postgresConfig['password']);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            $stmt = $pdo->query("SELECT * FROM kobo_data ORDER BY start DESC LIMIT 50");
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            error_log("PostgreSQL Error: " . $e->getMessage());
            return [];
        }
    }
    
    public function getMySQLData() {
        try {
            $mysqli = new mysqli(
                $this->mysqlConfig['host'],
                $this->mysqlConfig['user'],
                $this->mysqlConfig['password'],
                $this->mysqlConfig['database'],
                $this->mysqlConfig['port']
            );
            
            if ($mysqli->connect_error) {
                throw new Exception('MySQL Connection failed: ' . $mysqli->connect_error);
            }
            
            $result = $mysqli->query("SELECT * FROM kobo_data ORDER BY start DESC LIMIT 50");
            $data = [];
            
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $data[] = $row;
                }
                $result->free();
            }
            
            $mysqli->close();
            return $data;
            
        } catch (Exception $e) {
            error_log("MySQL Error: " . $e->getMessage());
            return [];
        }
    }
    
    public function render() {
        $postgresData = $this->getPostgresData();
        $mysqlData = $this->getMySQLData();
        
        $columns = [
            "Full Name",
            "Region", 
            "Zone",
            "Woreda",
            "Total Land",
            "Average Farm", 
            "Forest Land",
            "Grazing Land"
        ];
        
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Kobo Data Dashboard</title>
            <script src="https://cdn.tailwindcss.com"></script>
        </head>
        <body class="bg-gray-50">
            <div class="p-6 max-w-7xl mx-auto font-sans text-gray-800">
                <h1 class="text-4xl font-extrabold mb-2 text-indigo-700">
                    Kobo Data Dashboard
                </h1>
                <p class="text-lg mb-10 text-gray-600">
                    Ministry of Agriculture woreda-level data collected via Kobo Toolbox forms.
                </p>

                <!-- PostgreSQL Data -->
                <section class="mb-16">
                    <div class="bg-white shadow-lg rounded-lg p-6">
                        <h2 class="text-2xl font-semibold mb-4 text-blue-700">
                            PostgreSQL Data
                        </h2>
                        <div class="overflow-x-auto">
                            <table class="min-w-full border border-gray-200 rounded-lg table-auto">
                                <thead class="bg-blue-100 sticky top-0">
                                    <tr>
                                        <?php foreach ($columns as $col): ?>
                                            <th class="px-3 py-2 border-b border-gray-300 text-left text-sm font-medium text-gray-700">
                                                <?= htmlspecialchars($col) ?>
                                            </th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($postgresData as $idx => $row): ?>
                                        <tr class="<?= $idx % 2 === 0 ? 'bg-gray-50' : 'bg-white' ?>">
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['full_name'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['region'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['zone'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['woreda'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['total_land_area'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['average_farm_size'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['land_covered_by_forest'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['land_used_for_grazing'] ?? '') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-4 text-sm text-gray-500">
                            Total records from PostgreSQL: <?= count($postgresData) ?>
                        </p>
                    </div>
                </section>

                <!-- MySQL Data -->
                <section>
                    <div class="bg-white shadow-lg rounded-lg p-6">
                        <h2 class="text-2xl font-semibold mb-4 text-green-700">
                            MySQL Data
                        </h2>
                        <p class="text-gray-600 mb-4">
                            Ministry of Agriculture woreda-level data collected via Kobo Toolbox forms.
                        </p>
                        <div class="overflow-x-auto">
                            <table class="min-w-full border border-gray-200 rounded-lg table-auto">
                                <thead class="bg-green-100 sticky top-0">
                                    <tr>
                                        <?php foreach ($columns as $col): ?>
                                            <th class="px-3 py-2 border-b border-gray-300 text-left text-sm font-medium text-gray-700">
                                                <?= htmlspecialchars($col) ?>
                                            </th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($mysqlData as $idx => $row): ?>
                                        <tr class="<?= $idx % 2 === 0 ? 'bg-gray-50' : 'bg-white' ?>">
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['full_name'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['region'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['zone'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['woreda'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['total_land_area'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['average_farm_size'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['land_covered_by_forest'] ?? '') ?></td>
                                            <td class="px-3 py-2 border-b"><?= htmlspecialchars($row['land_used_for_grazing'] ?? '') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-4 text-sm text-gray-500">
                            Total records from MySQL: <?= count($mysqlData) ?>
                        </p>
                    </div>
                </section>
            </div>
        </body>
        </html>
        <?php
    }
}

// Display the dashboard
$dashboard = new Dashboard();
$dashboard->render();
?>