<?php
declare(strict_types=1);

namespace App\Services;

/** Writes a real Excel file (.xlsx) with nothing installed: plain XML files packed in a zip. */
final class Sheet
{
    /**
     * @param array<string, list<list<mixed>>> $sheets sheet name => rows; the first row is the heading.
     *        Numbers stay numbers, YYYY-MM-DD becomes a real date, everything else is text (never a formula).
     */
    public static function xlsx(array $sheets): string
    {
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $files = [];
        $list = $links = $types = '';
        $n = 0;
        foreach ($sheets as $name => $rows) {
            $n++;
            $title = mb_substr((string) preg_replace('#[\\\\/?*\[\]:]#', ' ', $name), 0, 31);
            $list .= '<sheet name="' . self::x($title) . "\" sheetId=\"{$n}\" r:id=\"r{$n}\"/>";
            $links .= "<Relationship Id=\"r{$n}\" Type=\"{$rel}/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
            $types .= "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $files["xl/worksheets/sheet{$n}.xml"] = $head . self::sheet($main, $rows);
        }
        $files['[Content_Types].xml'] = $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>';
        $files['_rels/.rels'] = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . "<Relationship Id=\"w\" Type=\"{$rel}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>";
        $files['xl/workbook.xml'] = $head . "<workbook xmlns=\"{$main}\" xmlns:r=\"{$rel}\"><sheets>{$list}</sheets></workbook>";
        $files['xl/_rels/workbook.xml.rels'] = $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $links . "<Relationship Id=\"s\" Type=\"{$rel}/styles\" Target=\"styles.xml\"/></Relationships>";
        $files['xl/styles.xml'] = $head . "<styleSheet xmlns=\"{$main}\"><numFmts count=\"1\"><numFmt numFmtId=\"164\" formatCode=\"dd\\-mmm\\-yyyy\"/></numFmts>"
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFEEF1F6"/></patternFill></fill></fills>'
            . '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            . '<cellXfs count="4"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/><xf numFmtId="164" applyNumberFormat="1"/><xf numFmtId="3" applyNumberFormat="1"/></cellXfs></styleSheet>';
        return self::zip($files);
    }

    private static function sheet(string $ns, array $rows): string
    {
        $widths = [];
        foreach (array_slice($rows, 0, 200) as $row) {
            foreach (array_values($row) as $c => $v) {
                $widths[$c] = min(48, max($widths[$c] ?? 9, mb_strlen((string) $v) + 2));
            }
        }
        $cols = '';
        foreach ($widths as $c => $w) {
            $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . "\" width=\"{$w}\" customWidth=\"1\"/>";
        }
        $out = "<worksheet xmlns=\"{$ns}\"><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>"
            . ($cols !== '' ? "<cols>{$cols}</cols>" : '') . '<sheetData>';
        foreach (array_values($rows) as $i => $row) {
            $out .= '<row>';
            foreach (array_values($row) as $v) {
                if ($v === null || $v === '') {
                    $out .= '<c/>';
                } elseif ($i > 0 && (is_int($v) || is_float($v))) {
                    $out .= '<c s="' . (floor((float) $v) == $v ? 3 : 0) . "\"><v>{$v}</v></c>";
                } elseif ($i > 0 && is_string($v) && preg_match('/^\d{4}-\d\d-\d\d$/', $v)) {
                    $out .= '<c s="2"><v>' . (int) round((strtotime($v . ' UTC') + 2209161600) / 86400) . '</v></c>';
                } else {
                    $out .= '<c t="inlineStr"' . ($i === 0 ? ' s="1"' : '') . '><is><t xml:space="preserve">' . self::x((string) $v) . '</t></is></c>';
                }
            }
            $out .= '</row>';
        }
        return $out . '</sheetData></worksheet>';
    }

    private static function x(string $s): string
    {
        return htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @param array<string,string> $files */
    private static function zip(array $files): string
    {
        $body = $index = '';
        $time = (int) ((date('G') << 11) | (date('i') << 5) | (date('s') >> 1));
        $day = (int) (((date('Y') - 1980) << 9) | (date('n') << 5) | date('j'));
        foreach ($files as $name => $data) {
            $packed = (string) gzdeflate($data, 6);
            $meta = pack('vvvvvVVVvv', 20, 0x0800, 8, $time, $day, crc32($data), strlen($packed), strlen($data), strlen($name), 0);
            $index .= "PK\x01\x02" . pack('v', 20) . $meta . pack('vvvVV', 0, 0, 0, 0, strlen($body)) . $name;
            $body .= "PK\x03\x04" . $meta . $name . $packed;
        }
        $n = count($files);
        return $body . $index . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $n, $n, strlen($index), strlen($body), 0);
    }

    /** Send it to the browser as a download. */
    public static function download(string $name, array $sheets): never
    {
        $data = self::xlsx($sheets);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) . '"');
        header('Content-Length: ' . strlen($data));
        header('Cache-Control: no-store');
        echo $data;
        exit;
    }
}
