<?php
/**
 * xlsx.php — Bộ ghi file .xlsx tối giản, KHÔNG cần thư viện ngoài (dùng ZipArchive).
 * Sinh file Excel chuẩn (mở không cảnh báo), hỗ trợ nhiều sheet, dòng tiêu đề in đậm,
 * ô số / ô chữ, tiếng Việt UTF-8.
 *
 * Cách dùng:
 *   $x = new SimpleXlsx();
 *   $x->addSheet('Tổng hợp', ['Cột A','Cột B'], [['x', 123], ['y', 456]]);
 *   $x->download('bao_cao.xlsx');
 */
class SimpleXlsx
{
    private array $sheets = [];

    /** @param string[] $headers @param array<array> $rows */
    public function addSheet(string $name, array $headers, array $rows): void
    {
        // Tên sheet Excel: tối đa 31 ký tự, bỏ ký tự cấm
        $name = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $name);
        $name = mb_substr($name, 0, 31);
        $this->sheets[] = ['name' => $name, 'headers' => $headers, 'rows' => $rows];
    }

    private function colLetter(int $i): string
    {
        $s = '';
        for ($n = $i + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26) . $s;
        }
        return $s;
    }

    private function esc($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function cell(int $col, int $row, $val, int $style = 0): string
    {
        $ref = $this->colLetter($col) . $row;
        $s   = $style ? " s=\"$style\"" : '';
        if (is_int($val) || is_float($val)) {
            return "<c r=\"$ref\"$s t=\"n\"><v>" . $val . "</v></c>";
        }
        if ($val === null || $val === '') {
            return "<c r=\"$ref\"$s/>";
        }
        return "<c r=\"$ref\"$s t=\"inlineStr\"><is><t xml:space=\"preserve\">" . $this->esc($val) . "</t></is></c>";
    }

    private function sheetXml(array $sheet): string
    {
        $rowsXml = '';
        $r = 1;
        // Tiêu đề (style 1 = đậm, nền xanh)
        if ($sheet['headers']) {
            $cells = '';
            foreach ($sheet['headers'] as $i => $h) $cells .= $this->cell($i, $r, $h, 1);
            $rowsXml .= "<row r=\"$r\">$cells</row>";
            $r++;
        }
        foreach ($sheet['rows'] as $row) {
            $cells = '';
            $i = 0;
            foreach ($row as $val) $cells .= $this->cell($i++, $r, $val);
            $rowsXml .= "<row r=\"$r\">$cells</row>";
            $r++;
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>' . $rowsXml . '</sheetData></worksheet>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E40AF"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border/></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '</cellXfs></styleSheet>';
    }

    private function build(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);

        $n = count($this->sheets);

        // [Content_Types].xml
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($i = 1; $i <= $n; $i++) {
            $ct .= "<Override PartName=\"/xl/worksheets/sheet$i.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        }
        $ct .= '</Types>';
        $zip->addFromString('[Content_Types].xml', $ct);

        // _rels/.rels
        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');

        // xl/workbook.xml + rels
        $sheetsTag = ''; $rels = '';
        for ($i = 1; $i <= $n; $i++) {
            $nm = htmlspecialchars($this->sheets[$i - 1]['name'], ENT_QUOTES | ENT_XML1, 'UTF-8');
            $sheetsTag .= "<sheet name=\"$nm\" sheetId=\"$i\" r:id=\"rId$i\"/>";
            $rels .= "<Relationship Id=\"rId$i\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$i.xml\"/>";
        }
        $stylesRid = 'rId' . ($n + 1);
        $rels .= "<Relationship Id=\"$stylesRid\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>";

        $zip->addFromString('xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetsTag . '</sheets></workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');

        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        for ($i = 1; $i <= $n; $i++) {
            $zip->addFromString("xl/worksheets/sheet$i.xml", $this->sheetXml($this->sheets[$i - 1]));
        }
        $zip->close();
        return $tmp;
    }

    public function download(string $filename): void
    {
        $tmp = $this->build();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($tmp));
        header('Cache-Control: no-store');
        readfile($tmp);
        @unlink($tmp);
        exit;
    }
}
