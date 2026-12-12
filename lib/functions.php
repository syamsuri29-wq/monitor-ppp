<?php
// lib/functions.php - Helper functions
require_once __DIR__ . '/RouterOSAPI.php';

function getMikroTikConfig($routerId = 1) {
    $config = require __DIR__ . '/../config.php';
    return $config['mikrotik'][$routerId] ?? $config['mikrotik'][1];
}

function getFonnteConfig() {
    $config = require __DIR__ . '/../config.php';
    return $config['fonnte'];
}

function connectMikroTik($routerId = 1) {
    $cfg = getMikroTikConfig($routerId);
    $api = new RouterOSAPI($cfg['host'], $cfg['port'], $cfg['user'], $cfg['pass']);
    $api->connect();
    return $api;
}

function getPPPActive($routerId = 1) {
    try {
        $api = connectMikroTik($routerId);
        $result = $api->query('/ppp/active/print');
        $api->close();
        
        // Filter out control sentences
        $data = [];
        foreach ($result as $row) {
            if (!isset($row['!done'], $row['!trap'], $row['!fatal'])) {
                $data[] = $row;
            }
        }
        return $data;
    } catch (Exception $e) {
        error_log("MikroTik $routerId active error: " . $e->getMessage());
        throw $e;
    }
}

function getPPPSecret($routerId = 1) {
    try {
        $api = connectMikroTik($routerId);
        $result = $api->query('/ppp/secret/print');
        $api->close();
        
        $data = [];
        foreach ($result as $row) {
            if (!isset($row['!done'], $row['!trap'], $row['!fatal'])) {
                $data[] = $row;
            }
        }
        return $data;
    } catch (Exception $e) {
        error_log("MikroTik $routerId secret error: " . $e->getMessage());
        throw $e;
    }
}

function getProp($item, ...$keys) {
    foreach ($keys as $key) {
        if (isset($item[$key])) return $item[$key];
    }
    return '-';
}

function formatWaktu() {
    date_default_timezone_set('Asia/Jakarta');
    return date('d/m/Y H:i:s');
}

function sendWhatsApp($message) {
    $fonnte = getFonnteConfig();
    
    if (empty($fonnte['token'])) {
        error_log("[WA] FONNTE_TOKEN not set");
        return false;
    }
    
    $payload = [
        'target' => $fonnte['target'],
        'message' => $message,
        'countryCode' => $fonnte['country_code']
    ];
    
    $ch = curl_init($fonnte['api_url']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($payload),
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . $fonnte['token'],
            'Content-Type: application/x-www-form-urlencoded'
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($response) {
        $result = json_decode($response, true);
        if ($httpCode === 200 && isset($result['status']) && $result['status'] === true) {
            error_log("[WA] Sent to " . $fonnte['target']);
            return true;
        } else {
            error_log("[WA] Failed: " . ($result['reason'] ?? $result['message'] ?? 'Unknown'));
        }
    } else {
        error_log("[WA] cURL error");
    }
    return false;
}

function loadState() {
    $config = require __DIR__ . '/../config.php';
    $file = $config['state_file'];
    
    if (!file_exists($file)) return [];
    
    $content = file_get_contents($file);
    $data = json_decode($content, true);
    return $data ?? [];
}

function saveState($state) {
    $config = require __DIR__ . '/../config.php';
    $file = $config['state_file'];
    $dir = dirname($file);
    
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    
    file_put_contents($file, json_encode($state, JSON_PRETTY_PRINT));
}

function checkConnectionChanges() {
    try {
        // Only monitor MikroTik 1 for WhatsApp notifications
        $active = getPPPActive(1);
        $current = [];
        
        foreach ($active as $item) {
            $name = getProp($item, 'name', 'user', 'username');
            if ($name) $current[$name] = $item;
        }
        
        $previous = loadState();
        
        // New active users
        foreach ($current as $name => $item) {
            if (!isset($previous[$name])) {
                $uptime = getProp($item, 'uptime', 'up-time');
                $service = getProp($item, 'service');
                $caller = getProp($item, 'caller', 'caller-id', 'callerId');
                $address = getProp($item, 'address', 'remote-address');
                
                $msg = "*User Baru Aktif*\n" .
                       "Nama: $name\n" .
                       "Service: $service\n" .
                       "Caller-ID: $caller\n" .
                       "Address: $address\n" .
                       "Uptime: $uptime\n" .
                       "Waktu: " . formatWaktu();
                sendWhatsApp($msg);
            }
        }
        
        // Offline users
        foreach ($previous as $name => $item) {
            if (!isset($current[$name])) {
                $msg = "*User Offline*\n" .
                       "Nama: $name\n" .
                       "Waktu: " . formatWaktu();
                sendWhatsApp($msg);
            }
        }
        
        saveState($current);
    } catch (Exception $e) {
        error_log("[WA] Check error: " . $e->getMessage());
    }
}

function jsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}