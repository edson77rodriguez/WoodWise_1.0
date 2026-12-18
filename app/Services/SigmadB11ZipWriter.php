<?php

namespace App\Services;

use RuntimeException;

/** Minimal ZIP writer for XLSX. Requires only core PHP + zlib, not ext-zip. */
final class SigmadB11ZipWriter
{
    private $handle;
    private array $entries = [];
    private int $offset = 0;

    public function __construct(private readonly string $path)
    {
        if (!function_exists('gzdeflate')) throw new RuntimeException('B11: zlib no disponible para crear XLSX');
        $dir=dirname($path);
        if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('B11: no se pudo crear directorio temporal');
        $this->handle=@fopen($path,'wb');
        if (!$this->handle) throw new RuntimeException('B11: no se pudo crear archivo temporal');
    }

    private static function dosTimeDate(?int $timestamp=null): array
    {
        $d=getdate($timestamp ?? time());
        $year=max(1980,min(2107,(int)$d['year']));
        $time=((int)$d['hours']<<11)|((int)$d['minutes']<<5)|((int)$d['seconds']>>1);
        $date=(($year-1980)<<9)|((int)$d['mon']<<5)|(int)$d['mday'];
        return [$time,$date];
    }

    private static function u32(int $value): int
    {
        return $value & 0xffffffff;
    }

    private function write(string $data): void
    {
        $n=strlen($data); $written=0;
        while ($written<$n) {
            $w=fwrite($this->handle,substr($data,$written));
            if ($w===false || $w===0) throw new RuntimeException('B11: error escribiendo XLSX');
            $written+=$w;
        }
        $this->offset+=$n;
    }

    public function add(string $name,string $data): void
    {
        if ($name==='' || str_contains($name,'\\') || str_starts_with($name,'/')) throw new RuntimeException('B11: nombre ZIP inválido');
        $name=str_replace('\\','/',$name);
        $crcHex=hash('crc32b',$data); $crc=(int)hexdec($crcHex);
        $compressed=gzdeflate($data,6);
        if ($compressed===false) throw new RuntimeException('B11: compresión XLSX falló');
        [$time,$date]=self::dosTimeDate();
        $usize=strlen($data); $csize=strlen($compressed); $nameLen=strlen($name); $localOffset=$this->offset;
        $local=pack('VvvvvvVVVvv',0x04034b50,20,0,8,$time,$date,self::u32($crc),$csize,$usize,$nameLen,0);
        $this->write($local.$name.$compressed);
        $this->entries[]=['name'=>$name,'crc'=>self::u32($crc),'csize'=>$csize,'usize'=>$usize,'time'=>$time,'date'=>$date,'offset'=>$localOffset];
    }

    public function close(): void
    {
        if (!is_resource($this->handle)) return;
        $centralStart=$this->offset;
        foreach ($this->entries as $e) {
            $name=$e['name']; $len=strlen($name);
            $central=pack('VvvvvvvVVVvvvvvVV',0x02014b50,0x0314,20,0,8,$e['time'],$e['date'],$e['crc'],$e['csize'],$e['usize'],$len,0,0,0,0,0,$e['offset']);
            $this->write($central.$name);
        }
        $centralSize=$this->offset-$centralStart; $count=count($this->entries);
        $this->write(pack('VvvvvVVv',0x06054b50,0,0,$count,$count,$centralSize,$centralStart,0));
        fclose($this->handle); $this->handle=null;
    }

    public function __destruct()
    {
        if (is_resource($this->handle)) { try { $this->close(); } catch (\Throwable) { @fclose($this->handle); } }
    }
}
