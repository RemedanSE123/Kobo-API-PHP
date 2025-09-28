<?php
// config.php
class DatabaseConfig {
    public static $mysql = [
        'host' => 'localhost',
        'user' => 'root',
        'password' => '',
        'database' => 'kobo_db',
        'port' => 3306
    ];
    
    public static $postgres = [
        'host' => 'localhost',
        'user' => 'postgres',
        'password' => 'admin',
        'database' => 'kobo_db',
        'port' => 5432
    ];
}

class KoboConfig {
    public static $api_url = "https://kf.kobotoolbox.org/api/v2/assets/aAU2bzBXuCX3TyJvCV2DpY/data/";
    public static $api_token = "d4935f6157f46fa24157a76474d4c26199463794";
}
?>