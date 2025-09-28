<?php
// fetch-pg.php
require_once 'config.php';

class KoboDataFetcherPG {
    private $pgConfig;
    private $koboConfig;
    
    public function __construct() {
        $this->pgConfig = DatabaseConfig::$postgres;
        $this->koboConfig = KoboConfig::class;
    }
    
    private function getValue($item, $key) {
        $value = $item[$key] ?? null;
        return $value === '' ? null : $value;
    }
    
    private function getNumericValue($item, $key) {
        $value = $item[$key] ?? null;
        if ($value === '' || $value === null) {
            return null;
        }
        return is_numeric($value) ? floatval($value) : null;
    }
    
    private function makeApiRequest() {
        // Check if cURL is available
        if (function_exists('curl_init')) {
            return $this->makeCurlRequest();
        } else {
            return $this->makeFileGetContentsRequest();
        }
    }
    
    private function makeCurlRequest() {
        $ch = curl_init();
        
        curl_setopt_array($ch, [
            CURLOPT_URL => $this->koboConfig::$api_url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER => [
                'Authorization: Token ' . $this->koboConfig::$api_token,
                'Accept: application/json',
                'User-Agent: Kobo-Dashboard/1.0'
            ]
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new Exception('cURL Error: ' . $error);
        }
        
        return ['response' => $response, 'httpCode' => $httpCode];
    }
    
    private function makeFileGetContentsRequest() {
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ],
            'http' => [
                'method' => 'GET',
                'header' => [
                    'Authorization: Token ' . $this->koboConfig::$api_token,
                    'Accept: application/json',
                    'User-Agent: Kobo-Dashboard/1.0'
                ],
                'timeout' => 30,
                'ignore_errors' => true
            ]
        ]);
        
        $response = file_get_contents($this->koboConfig::$api_url, false, $context);
        
        if ($response === false) {
            $error = error_get_last();
            throw new Exception('file_get_contents Error: ' . ($error['message'] ?? 'Unknown error'));
        }
        
        $httpCode = 200;
        if (isset($http_response_header[0])) {
            preg_match('/HTTP\/[0-9\.]+\s+([0-9]+)/', $http_response_header[0], $matches);
            $httpCode = isset($matches[1]) ? intval($matches[1]) : 200;
        }
        
        return ['response' => $response, 'httpCode' => $httpCode];
    }
    
    public function fetchDataToPostgreSQL() {
        try {
            echo "\n=== Starting PostgreSQL fetch ===\n";
            
            // Set timeout
            set_time_limit(35);
            
            // Make API request
            $apiResult = $this->makeApiRequest();
            $response = $apiResult['response'];
            $httpCode = $apiResult['httpCode'];
            
            // Check if response is HTML (error)
            if (strpos(trim($response), '<!DOCTYPE') === 0 || strpos($response, '<html') !== false) {
                throw new Exception("Kobo API returned HTML instead of JSON. Status: " . $httpCode);
            }
            
            $data = json_decode($response, true);
            
            if ($httpCode !== 200) {
                throw new Exception("Kobo API returned $httpCode: " . (is_string($data) ? $data : json_encode($data)));
            }
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception('JSON decode error: ' . json_last_error_msg());
            }
            
            echo "Kobo API data received: " . (isset($data['results']) ? count($data['results']) : 0) . " results\n";
            
            $insertedCount = 0;
            
            if (isset($data['results']) && count($data['results']) > 0) {
                echo "Processing " . count($data['results']) . " results for PostgreSQL...\n";
                
                // Connect to PostgreSQL
                $dsn = "pgsql:host={$this->pgConfig['host']};port={$this->pgConfig['port']};dbname={$this->pgConfig['database']}";
                $pdo = new PDO($dsn, $this->pgConfig['user'], $this->pgConfig['password']);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                
                echo "✅ Connected to PostgreSQL database\n";
                
                // Get existing instance_ids
                $existingInstanceIds = [];
                $stmt = $pdo->query('SELECT instance_id FROM kobo_data');
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $existingInstanceIds[$row['instance_id']] = true;
                }
                
                echo "Found " . count($existingInstanceIds) . " existing records in PostgreSQL\n";
                
                // Filter new records
                $newRecords = array_filter($data['results'], function($item) use ($existingInstanceIds) {
                    $instanceId = $item['meta/instanceID'] ?? null;
                    return $instanceId && !isset($existingInstanceIds[$instanceId]);
                });
                
                echo "Found " . count($newRecords) . " new records to insert\n";
                
                if (count($newRecords) > 0) {
                    // Prepare insert statement
                    $insertStmt = $pdo->prepare("
                        INSERT INTO kobo_data (
                            formhub_uuid, start, \"end\", deviceid, full_name, date_of_data_collection,
                            contact_information, region, zone, woreda,
                            total_land_area, land_covered_by_forest, land_used_for_grazing,
                            average_farm_size, instance_id, submission_status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    
                    foreach ($newRecords as $index => $item) {
                        try {
                            // Get all values
                            $formhub_uuid = $this->getValue($item, 'formhub/uuid');
                            $start = $this->getValue($item, 'start');
                            $end = $this->getValue($item, 'end');
                            $deviceid = $this->getValue($item, 'deviceid');
                            $full_name = $this->getValue($item, 'group_tb19q41/Full_Name');
                            $date_of_data_collection = $this->getValue($item, 'group_tb19q41/Date_of_Data_Collection');
                            $contact_information = $this->getValue($item, 'group_tb19q41/Contact_Information');
                            $region = $this->getValue($item, 'group_gn93v47/region');
                            $zone = $this->getValue($item, 'group_gn93v47/zone');
                            $woreda = $this->getValue($item, 'group_gn93v47/woreda');
                            $total_land_area = $this->getNumericValue($item, 'group_ub8oj58/Total_land_area_of_the_woreda');
                            $land_covered_by_forest = $this->getNumericValue($item, 'group_ub8oj58/Land_covered_by_forest');
                            $land_used_for_grazing = $this->getNumericValue($item, 'group_ub8oj58/Land_used_for_grazing');
                            $average_farm_size = $this->getNumericValue($item, 'group_ub8oj58/Average_farm_size');
                            $instance_id = $this->getValue($item, 'meta/instanceID');
                            $submission_status = $this->getValue($item, '_status');
                            
                            // Execute insert
                            $insertStmt->execute([
                                $formhub_uuid,
                                $start,
                                $end,
                                $deviceid,
                                $full_name,
                                $date_of_data_collection,
                                $contact_information,
                                $region,
                                $zone,
                                $woreda,
                                $total_land_area,
                                $land_covered_by_forest,
                                $land_used_for_grazing,
                                $average_farm_size,
                                $instance_id,
                                $submission_status
                            ]);
                            
                            $insertedCount++;
                            echo "✅ Inserted new record " . ($index + 1) . "/" . count($newRecords) . "\n";
                            
                        } catch (Exception $itemError) {
                            echo "❌ Error inserting new record " . ($index + 1) . ": " . $itemError->getMessage() . "\n";
                        }
                    }
                } else {
                    echo "No new records to insert.\n";
                }
            } else {
                echo "No results found in API response.\n";
            }
            
            echo "📊 Inserted $insertedCount new records out of " . (isset($data['results']) ? count($data['results']) : 0) . " total\n";
            
            return [
                'success' => true,
                'inserted' => $insertedCount,
                'totalResults' => isset($data['results']) ? count($data['results']) : 0,
                'message' => "Processed " . (isset($data['results']) ? count($data['results']) : 0) . " results, inserted $insertedCount new records into PostgreSQL"
            ];
            
        } catch (Exception $err) {
            echo "PostgreSQL ERROR: " . $err->getMessage() . "\n";
            return null;
        }
    }
}

// Check requirements
echo "Checking PHP requirements for PostgreSQL...\n";

$requirements = [
    'pdo_pgsql' => extension_loaded('pdo_pgsql'),
    'curl' => extension_loaded('curl'),
    'openssl' => extension_loaded('openssl'),
    'json' => extension_loaded('json')
];

foreach ($requirements as $ext => $loaded) {
    echo "  $ext: " . ($loaded ? "✅" : "❌") . "\n";
}

if (!$requirements['pdo_pgsql']) {
    die("❌ pdo_pgsql extension is required but not loaded.\n");
}

if (!$requirements['curl'] && !$requirements['openssl']) {
    die("❌ Either cURL or OpenSSL extension is required for HTTPS requests.\n");
}

// Start the fetcher
echo "Starting Kobo data fetcher for PostgreSQL...\n";

$fetcher = new KoboDataFetcherPG();

// Run immediately
$result = $fetcher->fetchDataToPostgreSQL();

// For continuous operation
if ($result !== null) {
    echo "Initial fetch completed successfully. Setting up 30-second interval...\n";
    
    while (true) {
        sleep(30);
        echo "\n" . date('Y-m-d H:i:s') . " - Running scheduled fetch...\n";
        $fetcher->fetchDataToPostgreSQL();
    }
} else {
    echo "Initial fetch failed. Please check the error above.\n";
}
?>