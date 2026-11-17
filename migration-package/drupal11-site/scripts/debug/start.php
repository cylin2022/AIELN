<?php

require_once __DIR__ . '/vendor/autoload.php';

use MHz\MysqlVector\VectorTable;

// Database credentials from DDEV settings
$mysqli = new mysqli("db", "db", "db", "db", 3306);

// Check connection
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error . "\n");
}

echo "✓ Connected to MySQL successfully!\n\n";

// Configure vector table
$tableName = "eln_vector_table";
$dimension = 768;  // nomic-embed-text dimension (Ollama)
$engine = 'InnoDB';

echo "Initializing Vector Table\n";
echo "========================\n";
echo "Table name: {$tableName}\n";
echo "Dimension: {$dimension}\n";
echo "Engine: {$engine}\n\n";

try {
    $vectorTable = new VectorTable($mysqli, $tableName, $dimension, $engine);
    
    // This creates the vector table and COSIM function
    echo "Creating tables and functions...\n";
    $vectorTable->initialize();
    
    echo "\n✓ Vector table '{$tableName}_vectors' created!\n";
    echo "✓ COSIM function created!\n";
    echo "✓ Binary code index created!\n\n";
    echo "You can now use this table to store and search vectors.\n";
    
} catch (Exception $e) {
    echo "\n✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}

$mysqli->close();
echo "\n✓ Setup complete!\n";