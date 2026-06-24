<?php

class FileCache {
    private string $cacheDir;

    public function __construct(?string $cacheDir = null) {
        $this->cacheDir = $cacheDir ?? __DIR__ . '/cache';
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0755, true);
        }
    }

    public function get(string $key): mixed {
        $file = $this->cacheDir . '/' . md5($key) . '.cache';
        if (!file_exists($file)) return false;

        $data = unserialize(file_get_contents($file));
        if ($data['expires'] !== 0 && $data['expires'] < time()) {
            unlink($file);
            return false;
        }

        return $data['value'];
    }

    public function set(string $key, mixed $value, int $duration = 3600): void {
        $file = $this->cacheDir . '/' . md5($key) . '.cache';
        file_put_contents($file, serialize([
            'value'   => $value,
            'expires' => $duration > 0 ? time() + $duration : 0,
        ]));
    }

    public function delete(string $key): void {
        $file = $this->cacheDir . '/' . md5($key) . '.cache';
        if (file_exists($file)) unlink($file);
    }
}
