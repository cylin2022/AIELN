<?php

$query_json = file_get_contents('query_vector.json');
$query_data = json_decode($query_json, true);
$query_vector = $query_data['embedding'];

$db_output = file_get_contents('node_1652_vector.txt');
// Remove the header "vector\n"
$db_output = preg_replace('/^vector\n/', '', $db_output);
$db_vector = json_decode($db_output, true);

if (!$query_vector || !$db_vector) {
    echo "Error decoding vectors.\n";
    echo "Query vector count: " . (is_array($query_vector) ? count($query_vector) : 'null') . "\n";
    echo "DB vector count: " . (is_array($db_vector) ? count($db_vector) : 'null') . "\n";
    exit(1);
}

function cosineSimilarity($vec1, $vec2) {
    $dotProduct = 0;
    $mag1 = 0;
    $mag2 = 0;

    foreach ($vec1 as $i => $val) {
        $dotProduct += $val * $vec2[$i];
        $mag1 += $val * $val;
        $mag2 += $vec2[$i] * $vec2[$i];
    }

    return $dotProduct / (sqrt($mag1) * sqrt($mag2));
}

$similarity = cosineSimilarity($query_vector, $db_vector);
echo "Cosine Similarity: " . $similarity . "\n";
?>
