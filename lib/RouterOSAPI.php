<?php
// lib/RouterOSAPI.php - Simple RouterOS API Client for PHP
class RouterOSAPI {
    private $host;
    private $port;
    private $user;
    private $pass;
    private $socket;
    private $connected = false;
    private $timeout = 10;

    public function __construct($host, $port, $user, $pass, $timeout = 10) {
        $this->host = $host;
        $this->port = $port;
        $this->user = $user;
        $this->pass = $pass;
        $this->timeout = $timeout;
    }

    public function connect() {
        if ($this->connected) return true;
        
        $errno = 0;
        $errstr = '';
        // Use stream_context_create for better timeout control
        $context = stream_context_create([
            'socket' => [
                'bindto' => '0:0',
            ]
        ]);
        
        $this->socket = @stream_socket_client(
            "tcp://{$this->host}:{$this->port}",
            $errno,
            $errstr,
            $this->timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );
        
        if (!$this->socket) {
            throw new Exception("Connection failed: $errstr ($errno)");
        }
        
        // Set both read and write timeout
        stream_set_timeout($this->socket, $this->timeout);
        stream_set_blocking($this->socket, true);
        
        // Login
        $this->write('/login');
        $this->write('=name=' . $this->user);
        $this->write('=password=' . $this->pass);
        $this->write('', true); // End of sentence
        
        $response = $this->read();
        if (isset($response[0]['!trap'])) {
            throw new Exception("Login failed: " . ($response[0]['!trap'] ?? 'Unknown error'));
        }
        
        $this->connected = true;
        return true;
    }

    public function write($command, $isLast = false) {
        if (!$this->connected) $this->connect();
        
        $length = strlen($command);
        $this->writeBytes($this->encodeLength($length));
        $this->writeBytes($command);
        
        if ($isLast) {
            $this->writeBytes("\x00");
        }
    }

    public function read() {
        $response = [];
        $startTime = time();
        
        while (true) {
            // Check overall timeout
            if (time() - $startTime > $this->timeout) {
                throw new Exception("Read timeout exceeded");
            }
            
            $length = $this->readLength();
            if ($length === 0) break;
            if ($length === false) throw new Exception("Connection lost");
            
            $data = $this->readBytes($length);
            $sentence = $this->parseSentence($data);
            $response[] = $sentence;
            
            if (isset($sentence['!done'])) break;
            if (isset($sentence['!trap'])) break;
            if (isset($sentence['!fatal'])) break;
        }
        return $response;
    }

    public function query($command, $params = []) {
        $this->write($command);
        foreach ($params as $key => $value) {
            $this->write("=$key=$value");
        }
        $this->write('', true);
        return $this->read();
    }

    public function close() {
        if ($this->socket) {
            fclose($this->socket);
            $this->socket = null;
            $this->connected = false;
        }
    }

    private function writeBytes($data) {
        if (!$this->socket) throw new Exception("Not connected");
        $written = @fwrite($this->socket, $data);
        if ($written === false || $written !== strlen($data)) {
            throw new Exception("Failed to write to socket");
        }
    }

    private function readBytes($length) {
        $data = '';
        $startTime = time();
        
        while (strlen($data) < $length) {
            if (time() - $startTime > $this->timeout) {
                throw new Exception("Read bytes timeout");
            }
            
            $chunk = @fread($this->socket, $length - strlen($data));
            if ($chunk === false || $chunk === '') {
                $info = stream_get_meta_data($this->socket);
                if ($info['timed_out']) {
                    throw new Exception("Socket read timed out");
                }
                throw new Exception("Connection lost while reading");
            }
            $data .= $chunk;
        }
        return $data;
    }

    private function encodeLength($length) {
        if ($length < 0x80) {
            return chr($length);
        } elseif ($length < 0x4000) {
            return chr(0x80 | ($length >> 8)) . chr($length & 0xFF);
        } elseif ($length < 0x200000) {
            return chr(0xC0 | ($length >> 16)) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF);
        } elseif ($length < 0x10000000) {
            return chr(0xE0 | ($length >> 24)) . chr(($length >> 16) & 0xFF) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF);
        } else {
            return chr(0xF0) . chr(($length >> 24) & 0xFF) . chr(($length >> 16) & 0xFF) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF);
        }
    }

    private function readLength() {
        $first = $this->readBytes(1);
        if ($first === '') return false;
        $first = ord($first);
        
        if ($first < 0x80) return $first;
        if ($first < 0xC0) return (($first & 0x3F) << 8) | ord($this->readBytes(1));
        if ($first < 0xE0) return (($first & 0x1F) << 16) | (ord($this->readBytes(1)) << 8) | ord($this->readBytes(1));
        if ($first < 0xF0) return (($first & 0x0F) << 24) | (ord($this->readBytes(1)) << 16) | (ord($this->readBytes(1)) << 8) | ord($this->readBytes(1));
        
        return (ord($this->readBytes(1)) << 24) | (ord($this->readBytes(1)) << 16) | (ord($this->readBytes(1)) << 8) | ord($this->readBytes(1));
    }

    private function parseSentence($data) {
        $result = [];
        $parts = explode("\x00", $data);
        foreach ($parts as $part) {
            if ($part === '') continue;
            if (strpos($part, '=') === 0) {
                $eqPos = strpos($part, '=', 1);
                if ($eqPos !== false) {
                    $key = substr($part, 1, $eqPos - 1);
                    $value = substr($part, $eqPos + 1);
                    $result[$key] = $value;
                }
            }
        }
        return $result;
    }

    public function __destruct() {
        $this->close();
    }
}