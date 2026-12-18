<?php

namespace App\Services;

use RuntimeException;

/**
 * Conservative ZIP writer for XLSX.
 *
 * R102 deliberately stores entries without DEFLATE. XLSX does not require
 * compression, and STORE removes a whole class of compatibility problems
 * caused by subtle zlib/CRC/stream differences across shared-hosting builds.
 * The archive is intentionally ZIP32 because B11 caps the exported catalogue.
 */
final class SigmadB11ZipWriter
{
    private $handle;
    private array $entries = [];
    private int $offset = 0;
    private bool $closed = false;

    public function __construct(private readonly string $path)
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('B11: no se pudo crear directorio temporal');
        }
        $this->handle = @fopen($path, 'wb');
        if (!$this->handle) {
            throw new RuntimeException('B11: no se pudo crear archivo temporal');
        }
    }

    private static function dosTimeDate(?int $timestamp = null): array
    {
        $d = getdate($timestamp ?? time());
        $year = max(1980, min(2107, (int) $d['year']));
        $time = ((int) $d['hours'] << 11) | ((int) $d['minutes'] << 5) | ((int) $d['seconds'] >> 1);
        $date = (($year - 1980) << 9) | ((int) $d['mon'] << 5) | (int) $d['mday'];
        return [$time, $date];
    }

    private static function u32(int $value): int
    {
        return $value & 0xffffffff;
    }

    private function write(string $data): void
    {
        $length = strlen($data);
        $written = 0;
        while ($written < $length) {
            $n = fwrite($this->handle, substr($data, $written));
            if ($n === false || $n === 0) {
                throw new RuntimeException('B11: error escribiendo XLSX');
            }
            $written += $n;
        }
        $this->offset += $length;
    }

    public function add(string $name, string $data): void
    {
        if ($this->closed) {
            throw new RuntimeException('B11: ZIP ya cerrado');
        }
        $name = str_replace('\\', '/', $name);
        if ($name === '' || str_starts_with($name, '/') || str_contains($name, '../') || str_contains($name, "\0")) {
            throw new RuntimeException('B11: nombre ZIP inválido');
        }

        $crc = (int) hexdec(hash('crc32b', $data));
        [$time, $date] = self::dosTimeDate();
        $size = strlen($data);
        $nameLength = strlen($name);
        $localOffset = $this->offset;

        // Local file header. Method 0 = STORE; no data descriptor; ASCII paths only.
        $local = pack(
            'VvvvvvVVVvv',
            0x04034b50,
            20,
            0,
            0,
            $time,
            $date,
            self::u32($crc),
            $size,
            $size,
            $nameLength,
            0
        );
        $this->write($local . $name . $data);

        $this->entries[] = [
            'name' => $name,
            'crc' => self::u32($crc),
            'size' => $size,
            'time' => $time,
            'date' => $date,
            'offset' => $localOffset,
        ];
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }
        if (!is_resource($this->handle)) {
            throw new RuntimeException('B11: descriptor ZIP no disponible');
        }

        $centralStart = $this->offset;
        foreach ($this->entries as $entry) {
            $name = $entry['name'];
            $nameLength = strlen($name);

            // version made by = 20 (MS-DOS / ZIP 2.0) for conservative compatibility.
            $central = pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0,
                0,
                $entry['time'],
                $entry['date'],
                $entry['crc'],
                $entry['size'],
                $entry['size'],
                $nameLength,
                0,
                0,
                0,
                0,
                0,
                $entry['offset']
            );
            $this->write($central . $name);
        }

        $centralSize = $this->offset - $centralStart;
        $count = count($this->entries);
        if ($count > 65535 || $centralStart > 0xffffffff || $centralSize > 0xffffffff) {
            throw new RuntimeException('B11: XLSX excede límites ZIP32');
        }

        $this->write(pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            $count,
            $count,
            $centralSize,
            $centralStart,
            0
        ));

        if (!fflush($this->handle)) {
            throw new RuntimeException('B11: no se pudo finalizar XLSX');
        }
        fclose($this->handle);
        $this->handle = null;
        $this->closed = true;
        clearstatcache(true, $this->path);
    }

    public function __destruct()
    {
        if (!$this->closed && is_resource($this->handle)) {
            try {
                $this->close();
            } catch (\Throwable) {
                @fclose($this->handle);
            }
        }
    }
}
