<?php

namespace App\Services;

use RuntimeException;

/** Small OpenXML workbook writer tailored to audited SIGMAD exports. */
final class SigmadB11XlsxWriter
{
    public const STYLE_NORMAL=0, STYLE_TITLE=1, STYLE_SECTION=2, STYLE_HEADER=3, STYLE_LABEL=4,
        STYLE_INT=5, STYLE_DEC2=6, STYLE_DEC4=7, STYLE_WARNING=8, STYLE_HASH=9, STYLE_NOTE=10, STYLE_DEC5=11, STYLE_TEXT=12;

    private array $sheets=[];

    public function addSheet(string $name,array $rows,array $options=[]): void
    {
        if ($name==='' || strlen($name)>31 || strpbrk($name, '\\/?*[]:')!==false) throw new RuntimeException('B11: nombre de hoja inválido');
        if (isset($this->sheets[$name])) throw new RuntimeException('B11: hoja duplicada');
        $this->sheets[$name]=['rows'=>$rows,'options'=>$options];
    }

    private static function esc(string $v): string
    {
        $v=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u','',$v) ?? '';
        return htmlspecialchars($v,ENT_XML1|ENT_QUOTES,'UTF-8');
    }

    private static function col(int $n): string
    {
        $s=''; while ($n>0) { $n--; $s=chr(65+($n%26)).$s; $n=intdiv($n,26); } return $s;
    }

    private static function cellXml(int $row,int $col,mixed $value,int $style): string
    {
        $ref=self::col($col).$row;
        if ($value===null || $value==='') return '<c r="'.$ref.'" s="'.$style.'"/>';
        if (is_int($value) || is_float($value)) {
            if (!is_finite((float)$value)) return '<c r="'.$ref.'" s="'.$style.'"/>';
            return '<c r="'.$ref.'" s="'.$style.'"><v>'.sprintf('%.15g',(float)$value).'</v></c>';
        }
        if (is_bool($value)) $value=$value?'Sí':'No';
        $text=(string)$value;
        $space=(trim($text)!==$text)?' xml:space="preserve"':'';
        return '<c r="'.$ref.'" t="inlineStr" s="'.$style.'"><is><t'.$space.'>'.self::esc($text).'</t></is></c>';
    }

    private static function rowXml(int $r,array $cells,?float $height=null): string
    {
        $attrs=' r="'.$r.'"'; if ($height!==null) $attrs.=' ht="'.$height.'" customHeight="1"';
        $xml='<row'.$attrs.'>'; $c=1;
        foreach ($cells as $cell) {
            if (is_array($cell) && array_key_exists('v',$cell)) { $v=$cell['v']; $s=(int)($cell['s']??self::STYLE_NORMAL); }
            else { $v=$cell; $s=self::STYLE_NORMAL; }
            $xml.=self::cellXml($r,$c++,$v,$s);
        }
        return $xml.'</row>';
    }

    private static function sheetXml(array $sheet): string
    {
        $rows=$sheet['rows']; $o=$sheet['options']; $maxCols=1;
        foreach ($rows as $row) $maxCols=max($maxCols,count($row['cells']??$row));
        $maxRows=max(1,count($rows)); $last=self::col($maxCols).$maxRows;
        $freeze=(int)($o['freeze_rows']??0);
        $view='<sheetView workbookViewId="0">'.($freeze>0?'<pane ySplit="'.$freeze.'" topLeftCell="A'.($freeze+1).'" activePane="bottomLeft" state="frozen"/>':'').'</sheetView>';
        $cols=''; foreach (($o['widths']??[]) as $i=>$w) $cols.='<col min="'.($i+1).'" max="'.($i+1).'" width="'.max(4,min(80,(float)$w)).'" customWidth="1"/>';
        $sheetData=''; $r=1;
        foreach ($rows as $row) { $cells=$row['cells']??$row; $sheetData.=self::rowXml($r++,$cells,isset($row['height'])?(float)$row['height']:null); }
        $merge=''; $merges=$o['merges']??[]; if ($merges) { $merge='<mergeCells count="'.count($merges).'">'; foreach($merges as $m)$merge.='<mergeCell ref="'.self::esc($m).'"/>'; $merge.='</mergeCells>'; }
        $filter=''; if (!empty($o['autofilter'])) $filter='<autoFilter ref="'.self::esc((string)$o['autofilter']).'"/>';
        $tab=''; if (!empty($o['tab_color'])) $tab='<sheetPr><tabColor rgb="'.preg_replace('/[^A-Fa-f0-9]/','',(string)$o['tab_color']).'"/></sheetPr>';
        $landscape=!empty($o['landscape']);
        $page='<pageMargins left="0.35" right="0.35" top="0.5" bottom="0.5" header="0.2" footer="0.2"/><pageSetup orientation="'.($landscape?'landscape':'portrait').'" fitToWidth="1" fitToHeight="0" paperSize="9"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$tab.'<dimension ref="A1:'.$last.'"/><sheetViews>'.$view.'</sheetViews><sheetFormatPr defaultRowHeight="15"/>'.($cols?'<cols>'.$cols.'</cols>':'').'<sheetData>'.$sheetData.'</sheetData>'.$merge.$filter.$page.'</worksheet>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<numFmts count="2"><numFmt numFmtId="164" formatCode="#\,##0.0000"/><numFmt numFmtId="165" formatCode="#\,##0.00000"/></numFmts>
<fonts count="5">
<font><sz val="10"/><name val="Aptos"/><family val="2"/></font>
<font><b/><sz val="18"/><color rgb="FFFFFFFF"/><name val="Aptos Display"/></font>
<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Aptos"/></font>
<font><b/><sz val="10"/><color rgb="FF14382B"/><name val="Aptos"/></font>
<font><sz val="9"/><color rgb="FF56625D"/><name val="Aptos"/></font>
</fonts>
<fills count="7"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF163D2D"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1B9870"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE9F4EE"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFF3CD"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF3F6F4"/><bgColor indexed="64"/></patternFill></fill></fills>
<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFD9E4DE"/></left><right style="thin"><color rgb="FFD9E4DE"/></right><top style="thin"><color rgb="FFD9E4DE"/></top><bottom style="thin"><color rgb="FFD9E4DE"/></bottom><diagonal/></border></borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="13">
<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>
<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>
<xf numFmtId="0" fontId="2" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>
<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
<xf numFmtId="1" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>
<xf numFmtId="0" fontId="3" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
<xf numFmtId="0" fontId="4" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>
<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>
<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>
<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>
</cellXfs>
<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles><dxfs count="0"/><tableStyles count="0" defaultTableStyle="TableStyleMedium2" defaultPivotStyle="PivotStyleLight16"/>
</styleSheet>';
    }

    public function save(string $path,array $properties=[]): void
    {
        if (!$this->sheets) throw new RuntimeException('B11: libro sin hojas');
        $zip=new SigmadB11ZipWriter($path);
        $sheetOverrides=''; $sheetTags=''; $rels=''; $i=1;
        foreach ($this->sheets as $name=>$sheet) {
            $zip->add('xl/worksheets/sheet'.$i.'.xml',self::sheetXml($sheet));
            $sheetOverrides.='<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetTags.='<sheet name="'.self::esc($name).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
            $rels.='<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
            $i++;
        }
        $styleRid=$i;
        $content='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'.$sheetOverrides.'</Types>';
        $zip->add('[Content_Types].xml',$content);
        $zip->add('_rels/.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>');
        $zip->add('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView/></bookViews><sheets>'.$sheetTags.'</sheets><calcPr calcId="0" fullCalcOnLoad="1"/></workbook>');
        $zip->add('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'<Relationship Id="rId'.$styleRid.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->add('xl/styles.xml',self::stylesXml());
        $now=gmdate('Y-m-d\TH:i:s\Z'); $title=self::esc((string)($properties['title']??'SIGMAD Forest Intelligence'));
        $creator=self::esc((string)($properties['creator']??'WoodWise · SIGMAD'));
        $zip->add('docProps/core.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>'.$title.'</dc:title><dc:creator>'.$creator.'</dc:creator><cp:lastModifiedBy>'.$creator.'</cp:lastModifiedBy><dcterms:created xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">'.$now.'</dcterms:modified></cp:coreProperties>');
        $names=array_keys($this->sheets); $titles=''; foreach($names as $n)$titles.='<vt:lpstr>'.self::esc($n).'</vt:lpstr>';
        $zip->add('docProps/app.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>WoodWise SIGMAD</Application><DocSecurity>0</DocSecurity><ScaleCrop>false</ScaleCrop><HeadingPairs><vt:vector size="2" baseType="variant"><vt:variant><vt:lpstr>Worksheets</vt:lpstr></vt:variant><vt:variant><vt:i4>'.count($names).'</vt:i4></vt:variant></vt:vector></HeadingPairs><TitlesOfParts><vt:vector size="'.count($names).'" baseType="lpstr">'.$titles.'</vt:vector></TitlesOfParts></Properties>');
        $zip->close();
    }
}
