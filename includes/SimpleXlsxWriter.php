<?php

class SimpleXlsxWriter {
    private $rows = array();
    private $sheetName;

    public function __construct($sheetName = 'Planilha') {
        $this->sheetName = $this->sanitizeSheetName($sheetName);
    }

    public function addRow($cells) {
        $this->rows[] = $cells;
    }

    public function output($filename) {
        if (!class_exists('ZipArchive')) {
            throw new Exception('Extensao PHP ZipArchive nao disponivel.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($tmp === false) {
            throw new Exception('Nao foi possivel criar arquivo temporario.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new Exception('Nao foi possivel iniciar o arquivo XLSX.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->relsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheetXml());
        $zip->close();

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $this->safeFilename($filename) . '"');
        header('Content-Length: ' . filesize($tmp));
        header('Cache-Control: max-age=0');
        readfile($tmp);
        unlink($tmp);
    }

    private function sheetXml() {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElement('worksheet');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

        $xml->startElement('sheetViews');
        $xml->startElement('sheetView');
        $xml->writeAttribute('workbookViewId', '0');
        $xml->startElement('pane');
        $xml->writeAttribute('ySplit', '2');
        $xml->writeAttribute('topLeftCell', 'A3');
        $xml->writeAttribute('activePane', 'bottomLeft');
        $xml->writeAttribute('state', 'frozen');
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();

        $xml->startElement('cols');
        $widths = array(42, 20, 20, 18);
        foreach ($widths as $i => $width) {
            $xml->startElement('col');
            $xml->writeAttribute('min', (string) ($i + 1));
            $xml->writeAttribute('max', (string) ($i + 1));
            $xml->writeAttribute('width', (string) $width);
            $xml->writeAttribute('customWidth', '1');
            $xml->endElement();
        }
        $xml->endElement();

        $xml->startElement('sheetData');
        foreach ($this->rows as $rowIndex => $row) {
            $xml->startElement('row');
            $xml->writeAttribute('r', (string) ($rowIndex + 1));
            foreach ($row as $colIndex => $value) {
                if ($rowIndex === 0 && $colIndex > 0) {
                    continue;
                }

                $cellRef = $this->cellRef($colIndex, $rowIndex);
                $isTitle = $rowIndex === 0;
                $isHeader = $rowIndex === 1;
                $isSubtotal = isset($row[0]) && $row[0] === 'SUBTOTAL';
                $isNumber = is_int($value) || is_float($value);
                $isNegativeDifference = $colIndex === 3 && $isNumber && (float) $value < 0 && !$isHeader && !$isTitle;

                $xml->startElement('c');
                $xml->writeAttribute('r', $cellRef);
                if ($isTitle) {
                    $xml->writeAttribute('s', '4');
                } elseif ($isHeader) {
                    $xml->writeAttribute('s', '2');
                } elseif ($isSubtotal && $isNumber) {
                    $xml->writeAttribute('s', '3');
                } elseif ($isSubtotal) {
                    $xml->writeAttribute('s', '2');
                } elseif ($isNegativeDifference) {
                    $xml->writeAttribute('s', '5');
                } elseif ($isNumber) {
                    $xml->writeAttribute('s', '1');
                } else {
                    $xml->writeAttribute('s', '0');
                }

                if ($isNumber) {
                    $xml->startElement('v');
                    $xml->text((string) $value);
                    $xml->endElement();
                } else {
                    $xml->writeAttribute('t', 'inlineStr');
                    $xml->startElement('is');
                    $xml->startElement('t');
                    $xml->text((string) $value);
                    $xml->endElement();
                    $xml->endElement();
                }

                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();

        if (!empty($this->rows)) {
            $xml->startElement('mergeCells');
            $xml->writeAttribute('count', '1');
            $xml->startElement('mergeCell');
            $xml->writeAttribute('ref', 'A1:D1');
            $xml->endElement();
            $xml->endElement();
        }

        $xml->endElement();
        return $xml->outputMemory();
    }

    private function stylesXml() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;R$&quot; #,##0.00"/></numFmts>'
            . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="20"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFADBD8"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFill="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '<dxfs count="0"/>'
            . '<tableStyles count="0" defaultTableStyle="TableStyleMedium2" defaultPivotStyle="PivotStyleLight16"/>'
            . '</styleSheet>';
    }

    private function workbookXml() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . htmlspecialchars($this->sheetName, ENT_XML1, 'UTF-8') . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function workbookRelsXml() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function relsXml() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function contentTypesXml() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function cellRef($colIndex, $rowIndex) {
        $col = '';
        $n = $colIndex + 1;
        while ($n > 0) {
            $r = ($n - 1) % 26;
            $col = chr(65 + $r) . $col;
            $n = (int) (($n - $r) / 26);
        }
        return $col . ($rowIndex + 1);
    }

    private function sanitizeSheetName($name) {
        $name = preg_replace('/[\\\\\\/\\?\\*\\[\\]\\:]/', ' ', $name);
        $name = trim($name);
        if ($name === '') $name = 'Planilha';
        return mb_substr($name, 0, 31, 'UTF-8');
    }

    private function safeFilename($filename) {
        $filename = preg_replace('/[^A-Za-z0-9_\\-\\.]/', '_', $filename);
        return $filename !== '' ? $filename : 'exportacao.xlsx';
    }
}
