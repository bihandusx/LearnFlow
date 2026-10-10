<?php

$host = "localhost";
$username = "root";

/*
|--------------------------------------------------------------------------
| IMPORTANT
|--------------------------------------------------------------------------
| Put the SAME password here that you entered when this worked:
|
| mysql.exe -u root -p
|
*/
$password = ""; // set this to your own local MySQL root password

$database = "learnflow_db";
$password = "root";
$port = 3306;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {

    $conn = new mysqli(
        $host,
        $username,
        $password,
        $database,
        $port
    );

    $conn->set_charset("utf8mb4");

} catch (mysqli_sql_exception $e) {

    die(
        "Database connection failed: " .
        $e->getMessage()
    );
}

?>