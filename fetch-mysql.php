<?php
// fetch-mysql.php
require_once 'config.php';

class KoboDataFetcher {
    private $mysqlConfig;
    private $koboConfig;
    
    public function __construct() {
        $this->mysqlConfig = DatabaseConfig::$mysql;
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
    
    public function fetchDataToMySQL() {
        try {
            echo "\n=== Starting MySQL fetch ===\n";
            
            // Set timeout
            set_time_limit(35);
            
            // Create stream context with SSL verification disabled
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
            
            // Fetch data from Kobo API using file_get_contents
            $response = file_get_contents($this->koboConfig::$api_url, false, $context);
            
            if ($response === false) {
                $error = error_get_last();
                throw new Exception('Failed to fetch data from Kobo API: ' . ($error['message'] ?? 'Unknown error'));
            }
            
            // Get HTTP response code from headers
            $httpCode = 200;
            foreach ($http_response_header as $header) {
                if (preg_match('/^HTTP\/\d\.\d\s+(\d+)/', $header, $matches)) {
                    $httpCode = intval($matches[1]);
                    break;
                }
            }
            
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
                echo "Processing " . count($data['results']) . " results for MySQL...\n";
                
                // Connect to MySQL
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
                
                echo "✅ Connected to MySQL database\n";
                
                // Get existing instance_ids
                $existingInstanceIds = [];
                $result = $mysqli->query('SELECT instance_id FROM kobo_data');
                if ($result) {
                    while ($row = $result->fetch_assoc()) {
                        $existingInstanceIds[$row['instance_id']] = true;
                    }
                    $result->free();
                }
                echo "Found " . count($existingInstanceIds) . " existing records in MySQL\n";
                
                // Filter new records
                $newRecords = array_filter($data['results'], function($item) use ($existingInstanceIds) {
                    $instanceId = $item['meta/instanceID'] ?? null;
                    return $instanceId && !isset($existingInstanceIds[$instanceId]);
                });
                
                echo "Found " . count($newRecords) . " new records to insert\n";
                
                if (count($newRecords) > 0) {
                    // Prepare insert statement
                    $stmt = $mysqli->prepare("
                        INSERT INTO kobo_data (
                            formhub_uuid, start, `end`, deviceid, full_name, date_of_data_collection,
                            contact_information, region, zone, woreda,
                            total_land_area, land_covered_by_forest, land_used_for_grazing,
                            average_farm_size, instance_id, submission_status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    
                    if (!$stmt) {
                        throw new Exception('Prepare failed: ' . $mysqli->error);
                    }
                    
                    foreach ($newRecords as $index => $item) {
                        try {
                            // Get all values as variables (not literals)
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
                            
                            // Bind parameters using variables
                            $stmt->bind_param(
                                'ssssssssssdddsss',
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
                            );
                            
                            if ($stmt->execute()) {
                                $insertedCount++;
                                echo "✅ Inserted new record " . ($index + 1) . "/" . count($newRecords) . "\n";
                            } else {
                                echo "❌ Failed to insert record " . ($index + 1) . ": " . $stmt->error . "\n";
                            }
                        } catch (Exception $itemError) {
                            echo "❌ Error inserting new record " . ($index + 1) . ": " . $itemError->getMessage() . "\n";
                        }
                    }
                    
                    $stmt->close();
                } else {
                    echo "No new records to insert.\n";
                }
                
                $mysqli->close();
            } else {
                echo "No results found in API response.\n";
            }
            
            echo "📊 Inserted $insertedCount new records out of " . (isset($data['results']) ? count($data['results']) : 0) . " total\n";
            
            return [
                'success' => true,
                'inserted' => $insertedCount,
                'totalResults' => isset($data['results']) ? count($data['results']) : 0,
                'message' => "Processed " . (isset($data['results']) ? count($data['results']) : 0) . " results, inserted $insertedCount new records into MySQL"
            ];
            
        } catch (Exception $err) {
            echo "MySQL ERROR: " . $err->getMessage() . "\n";
            return null;
        }
    }
}

// Start the fetcher
echo "Starting Kobo data fetcher for MySQL...\n";

$fetcher = new KoboDataFetcher();

// Run immediately
$result = $fetcher->fetchDataToMySQL();

// For continuous operation
if ($result !== null) {
    echo "Initial fetch completed successfully. Setting up 30-second interval...\n";
    
    while (true) {
        sleep(30);
        echo "\n" . date('Y-m-d H:i:s') . " - Running scheduled fetch...\n";
        $fetcher->fetchDataToMySQL();
    }
} else {
    echo "Initial fetch failed. Please check the error above.\n";
}
?>