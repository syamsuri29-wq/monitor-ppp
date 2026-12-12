<?php
// debug_connection.php - Step-by-step connection debug
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
set_time_limit(30);

echo "<h1>Connection Debug</h1>";
echo "<style>body{font-family:monospace;padding:20px} .ok{color:green} .err{color:red} .warn{color:orange} pre{background:#f5f5f5;padding:10px} .step{margin:10px 0;padding:10px;border:1px solid #ddd}</style>";

$host = 'us-3.hostddns.us';
$ports = [
    ['port' => 17409, 'label' => 'MikroTik 1 (Current Config)'],
    ['port' => 17690, 'label' => 'MikroTik 2 (Current Config)'],
    ['port' => 8728, 'label' => 'Standard API Port (Direct)'],
    ['port' => 8729, 'label' => 'Standard API-SSL Port (Direct)'],
];

echo "<h2>1. TCP Socket Test (fsockopen)</h2>";
foreach ($ports as $p) {
    echo "<div class='step'>";
    echo "<b>Testing {$p['label']}: {$host}:{$p['port']}</b><br>";
    
    $start = microtime(true);
    $errno = 0;
    $errstr = '';
    $socket = @fsockopen($host, $p['port'], $errno, $errstr, 5);
    $elapsed = round((microtime(true) - $start) * 1000);
    
    if ($socket) {
        echo "<span class='ok'>✓ Connected in {$elapsed}ms</span><br>";
        fclose($socket);
    } else {
        echo "<span class='err'>✗ Failed ({$elapsed}ms): errno={$errno}, errstr={$errstr}</span><br>";
    }
    echo "</div>";
}

echo "<h2>2. Stream Socket Test (stream_socket_client)</h2>";
foreach ($ports as $p) {
    echo "<div class='step'>";
    echo "<b>Testing {$p['label']}: {$host}:{$p['port']}</b><br>";
    
    $start = microtime(true);
    $errno = 0;
    $errstr = '';
    $ctx = stream_context_create(['socket' => ['bindto' => '0:0']]);
    $socket = @stream_socket_client("tcp://{$host}:{$p['port']}", $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $ctx);
    $elapsed = round((microtime(true) - $start) * 1000);
    
    if ($socket) {
        echo "<span class='ok'>✓ Connected in {$elapsed}ms</span><br>";
        
        // Try to send a simple RouterOS API login packet
        stream_set_timeout($socket, 3);
        $testPacket = chr(6) . '/login' . chr(0);  // Simple test
        $written = @fwrite($socket, $testPacket);
        echo "Write test: " . ($written ? "<span class='ok'>OK</span>" : "<span class='err'>Failed</span>") . "<br>";
        
        fclose($socket);
    } else {
        echo "<span class='err'>✗ Failed ({$elapsed}ms): errno={$errno}, errstr={$errstr}</span><br>";
    }
    echo "</div>";
}

echo "<h2>3. DNS Resolution</h2>";
$ips = gethostbynamel($host);
if ($ips) {
    echo "<span class='ok'>Resolved to: " . implode(', ', $ips) . "</span><br>";
} else {
    echo "<span class='err'>DNS resolution failed</span><br>";
}

echo "<h2>4. PHP Config</h2>";
echo "allow_url_fopen: " . (ini_get('allow_url_fopen') ? '<span class="ok">On</span>' : '<span class="err">Off</span>') . "<br>";
echo "max_execution_time: " . ini_get('max_execution_time') . "<br>";
echo "default_socket_timeout: " . ini_get('default_socket_timeout') . "<br>";
echo "sockets extension: " . (extension_loaded('sockets') ? '<span class="ok">Loaded</span>' : '<span class="warn">Not loaded</span>') . "<br>";

echo "<h2>5. Analysis</h2>";
echo "<div class='step'><b>Error 10060 = Connection Timeout</b><br>";
echo "Artinya: TCP SYN dikirim tapi tidak ada SYN-ACK balik.<br><br>";
echo "Penyebab paling mungkin:<br>";
echo "1. <b>Port Forwarding di VPN Server (us-3.hostddns.us) SALAH/TIDAK ADA</b><br>";
echo "   - Port 17409 harus forward ke MikroTik1_Internal_IP:8728<br>";
echo "   - Port 17690 harus forward ke MikroTik2_Internal_IP:8728<br><br>";
echo "2. <b>MikroTik API Service DISABLED</b><br>";
echo "   - Jalankan di MIKROTIK: <code>/ip service set api disabled=no port=8728</code><br><br>";
echo "3. <b>Firewall MikroTik BLOKIR</b><br>";
echo "   - Allow IP VPN Gateway di <code>/ip firewall filter</code> chain=input dst-port=8728<br><br>";
echo "4. <b>VPN Server Firewall BLOKIR forward</b><br>";
echo "   - Cek iptables/nftables di server us-3.hostddns.us<br><br>";
echo "5. <b>Port 8728/8729 di VPN Server langsung</b><br>";
echo "   - Test apakah us-3.hostddns.us:8728 langsung ke MikroTik (bukan port 17409)<br>";
echo "</div>";