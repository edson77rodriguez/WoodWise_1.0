<?php

declare(strict_types=1);

namespace App\Services\ForestVision;

/** Bounded-memory reader: validates complete JSON and emits one feature at a time. */
final class ForestVisionGeoJsonReader
{
    private const MAX_VALUE = 16 * 1024 * 1024;
    private string $buffer = '';
    private int $pos = 0;
    public function __construct(private $stream) {}

    public function eachFeature(callable $visit): int
    {
        $this->expect('{');
        $keys = []; $count = 0; $type = null;
        if ($this->peek() === '}') $this->bad();
        do {
            $key = $this->decode($this->value());
            if (!is_string($key) || isset($keys[$key]) || count($keys) >= 128) $this->bad();
            $keys[$key] = true; $this->expect(':');
            if ($key === 'crs') $this->bad();
            if ($key === 'features') {
                $this->expect('[');
                if ($this->peek() !== ']') {
                    do {
                        $f = $this->decode($this->value());
                        if (!is_array($f) || array_is_list($f)) $this->bad();
                        $visit($f); ++$count; unset($f);
                        if ($this->peek() !== ',') break;
                        $this->expect(',');
                    } while (true);
                }
                $this->expect(']');
            } else {
                $v = $this->decode($this->value());
                if ($key === 'type') $type = $v;
                unset($v);
            }
            if ($this->peek() !== ',') break;
            $this->expect(',');
        } while (true);
        $this->expect('}');
        if ($this->peek() !== null || $type !== 'FeatureCollection' || !isset($keys['features'])) $this->bad();
        return $count;
    }
    private function fill(): bool
    {
        if ($this->pos < strlen($this->buffer)) return true;
        $s = fread($this->stream, 65536);
        if ($s === false || ($s === '' && !feof($this->stream))) $this->bad();
        $this->buffer = $s; $this->pos = 0;
        return $s !== '';
    }
    private function peek(): ?string
    {
        while ($this->fill()) {
            $this->pos += strspn($this->buffer, " \r\n\t", $this->pos);
            if ($this->pos < strlen($this->buffer)) return $this->buffer[$this->pos];
        }
        return null;
    }
    private function expect(string $c): void
    {
        if ($this->peek() !== $c) $this->bad();
        ++$this->pos;
    }
    private function value(): string
    {
        $first = $this->peek(); if ($first === null) $this->bad();
        $raw = ''; $stack = []; $quoted = false; $escaped = false;
        $complex = $first === '{' || $first === '['; $string = $first === '"';
        if (!$complex && !$string) {
            while ($this->fill()) {
                $n = strcspn($this->buffer, ",]} \r\n\t", $this->pos);
                $raw .= substr($this->buffer, $this->pos, $n); $this->pos += $n;
                if (strlen($raw) > self::MAX_VALUE) $this->bad();
                if ($this->pos < strlen($this->buffer)) break;
            }
            if ($raw === '') $this->bad(); return $raw;
        }
        // Skip runs of ordinary characters in C; handle only JSON structural characters in PHP.
        do {
            if (!$this->fill()) $this->bad();
            if ($escaped) {
                $raw .= $this->buffer[$this->pos++]; $escaped = false;
            } else {
                $n = strcspn($this->buffer, $quoted ? '"\\' : '"{}[]', $this->pos);
                if ($n) { $raw .= substr($this->buffer, $this->pos, $n); $this->pos += $n; }
                if ($this->pos < strlen($this->buffer)) {
                    $c = $this->buffer[$this->pos++]; $raw .= $c;
                    if ($quoted) {
                        if ($c === '\\') $escaped = true;
                        elseif ($c === '"') { $quoted = false; if ($string && !$stack) break; }
                    } elseif ($c === '"') $quoted = true;
                    elseif ($c === '{' || $c === '[') { $stack[] = $c === '{' ? '}' : ']'; if (count($stack)>512) $this->bad(); }
                    elseif ($c === '}' || $c === ']') { if (array_pop($stack) !== $c) $this->bad(); if (!$stack) break; }
                }
            }
            if (strlen($raw) > self::MAX_VALUE) $this->bad();
        } while (true);
        if (strlen($raw) > self::MAX_VALUE) $this->bad(); return $raw;
    }
    private function decode(string $raw): mixed
    {
        try { return json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { $this->bad(); }
    }
    private function bad(): never { throw new ForestVisionException('GeoJSON inválido o unidad superior al límite de 16 MiB.'); }
}
