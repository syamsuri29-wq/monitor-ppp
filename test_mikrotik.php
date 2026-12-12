<?php
// test_mikrotik.php - Debug MikroTik connection with detailed logging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
set_time_limit(30);

require_once __DIR__ . '/lib/RouterOSAPI.php';

echo "<h1>MikroTik Connection Test</h1>";
echo "<style>body{font-family:monospace;padding:20px} .ok{color:green} .err{color:red} pre{background:#f5f5f5;padding:10px} .warn{color:orange} .debug{color:#666;font-size:12px}</style>";

// Test with different approaches
$tests = [
    // Direct API ports on VPN server
    ['id' => 'Direct-API', 'host' => 'us-3.hostddns.us', 'port' => 8728, 'user' => 'gem1234', 'pass' => 'gem1234', 'note' => 'Direct API port 8728 on VPN server'],
    ['id' => 'Direct-API-SSL', 'host' => 'us-3.hostddns.us', 'port' => 8729, 'user' => 'gem1234', 'pass' => 'gem1234', 'note' => 'Direct API-SSL port 8729 on VPN server'],
    ['id' => 'Direct-API-Admin', 'host' => 'us-3.hostddns.us', 'port' => 8728, 'user' => 'admin', 'pass' => 'gem1234', 'note' => 'Direct API port 8728 with admin user'],
    
    // Current config ports (via port forwarding)
    ['id' => 'MT1-Forward', 'host' => 'us-3.hostddns.us', 'port' => 17409, 'user' => 'gem1234', 'pass' => 'gem1234', 'note' => 'Port forward 17409 → MT1:8728'],
    ['id' => 'MT2-Forward', 'host' => 'us-3.hostddns.us', 'port' => 17690, 'user' => 'admin', 'pass' => 'gem1234', 'note' => 'Port forward 17690 → MT2:8728'],
];

foreach ($tests as $t) {
    echo "<div style='border:1px solid #ddd;margin:10px 0;padding:10px'>";
    echo "<h3>Testing {$t['id']}: {$t['host']}:{$t['port']}</h3>";
    echo "<span class='debug'>{$t['note']}</span><br>";
    
    try {
        echo "<span class='debug'>Creating RouterOSAPI with timeout=5...</span><br>";
        $api = new RouterOSAPI($t['host'], $t['port'], $t['user'], $t['pass'], 5);
        echo "<span class='ok'>✓ Constructor OK</span><br>";
        
        echo "<span class='debug'>Connecting...</span><br>";
        $api->connect();
        echo "<span class='ok'>✓ Connected & Logged in</span><br>";
        
        echo "<span class='debug'>Querying /ppp/active/print...</span><br>";
        $result = $api->query('/ppp/active/print');
        echo "<span class='ok'>✓ Query executed</span><br>";
        
        $active = [];
        foreach ($result as $row) {
            if (!isset($row['!done'], $row['!trap'], $row['!fatal'])) {
                $active[] = $row;
            }
        }
        echo "<b>Active users:</b> " . count($active) . "<br>";
        if ($active) {
            echo "<pre>" . print_r($active, true) . "</pre>";
        } else {
            echo "<span class='warn'>No active PPP users found</span><br>";
        }
        
        $api->close();
        echo "<hr>";
        
    } catch (Throwable $e) {
        echo "<span class='err'>✗ ERROR: " . htmlspecialchars($e->getMessage()) . "</span><br>";
        echo "<span class='debug'>File: " . $e->getFile() . ":" . $e->getLine() . "</span><br>";
        echo "<hr>";
    }
    echo "</div>";
}

echo "<h2>Quick TCP Test (fsockopen)</h2>";
$quickPorts = [8728, 8729, 17409, 17690];
foreach ($quickPorts as $port) {
    $start = microtime(true);
    $sock = @fsockopen('us-3.hostddns.us', $port, $errno, $errstr, 3);
    $time = round((microtime(true) - $start) * 1000);
    if ($sock) {
        echo "<span class='ok'>Port $port: Connected in {$time}ms</span><br>";
        fclose($sock);
    } else {
        echo "<span class='err'>Port $port: Failed ({$time}ms) errno=$errno</span><br>";
    }
}