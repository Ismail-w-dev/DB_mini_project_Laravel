<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

final class XlsxWriter
{
    /**
     * @param  list<list<string>>  $rows
     */
    public static function make(array $rows): string
    {
        $columns = '';
        foreach (range(1, max(1, count($rows[0] ?? []))) as $index) {
            $columns .= '<col min="'.$index.'" max="'.$index.'" width="26" customWidth="1"/>';
        }

        $body = '';
        foreach ($rows as $index => $row) {
            $body .= '<row r="'.($index + 1).'">';
            foreach ($row as $column => $value) {
                $style = $index === 0 ? ' s="1"' : '';
                $body .= '<c r="'.chr(65 + $column).($index + 1).'" t="inlineStr"'.$style.'><is><t>'.htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
            }
            $body .= '</row>';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

        $files = [
            '[Content_Types].xml' => $xml.'<Types xmlns="'.$package.'/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="'.$type.'.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="'.$type.'.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="'.$type.'.styles+xml"/></Types>',
            '_rels/.rels' => $xml.'<Relationships xmlns="'.$package.'/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $xml.'<workbook xmlns="'.$main.'" xmlns:r="'.$rel.'"><sheets><sheet name="Liste" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $xml.'<Relationships xmlns="'.$package.'/relationships"><Relationship Id="rId1" Type="'.$rel.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $xml.'<styleSheet xmlns="'.$main.'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf numFmtId="49" applyNumberFormat="1"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => $xml.'<worksheet xmlns="'.$main.'"><cols>'.$columns.'</cols><sheetData>'.$body.'</sheetData></worksheet>',
        ];

        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Spreadsheet cannot be created.');
        }
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    /**
     * @param  list<list<string>>  $rows
     */
    public static function download(array $rows, string $name): Response
    {
        return response(self::make($rows), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
