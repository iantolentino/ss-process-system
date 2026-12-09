<?php
// Plain text of an uploaded document, for search. Best effort: returns '' when the text cannot be read.
// shortcut: PDFs are read with a small built-in reader (compressed text streams, Tj/TJ text); scanned PDFs and
// PDFs with embedded-font encodings give little or no text. Old binary .doc/.xls/.ppt are not read.
const DOC_TEXT_MAX = 200000;   // characters kept per file

function doc_text(string $path): string {
    if (!is_file($path)) return '';
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    try {
        $text = match ($ext) {
            'txt', 'csv' => to_utf8((string) file_get_contents($path)),
            'docx' => zip_xml_text($path, ['word/document.xml']),
            'xlsx' => zip_xml_text($path, ['xl/sharedStrings.xml']),
            'pptx' => zip_xml_text($path, null),
            'pdf' => pdf_text((string) file_get_contents($path)),
            default => '',
        };
    } catch (Throwable $e) {
        log_line('error', 'WARN', 'text extraction failed', ['file' => basename($path), 'error' => $e->getMessage()]);
        return '';
    }
    return mb_substr(trim(preg_replace('/\s+/u', ' ', $text)), 0, DOC_TEXT_MAX);
}

function to_utf8(string $s): string {
    return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
}

// Text of the XML parts of an Office (zip) file; $parts null = every PowerPoint slide.
function zip_xml_text(string $path, ?array $parts): string {
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) return '';
    if ($parts === null) {
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) if (preg_match('#^ppt/slides/slide\d+\.xml$#', $zip->getNameIndex($i))) $parts[] = $zip->getNameIndex($i);
        natsort($parts);
    }
    $out = '';
    foreach ($parts as $p) {
        $xml = $zip->getFromName($p);
        if ($xml === false) continue;
        $xml = preg_replace('#</(w:p|a:p|si)>|<w:tab/>|<w:br/>#', ' $0 ', $xml);   // keep words apart
        $out .= ' ' . html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
    $zip->close();
    return $out;
}

function pdf_text(string $raw): string {
    $out = '';
    preg_match_all('/stream\r?\n(.*?)\r?\n?endstream/s', $raw, $streams);   // some writers (e.g. ReportLab) put no line break before endstream
    foreach ($streams[1] as $s) {
        $d = @gzuncompress($s);
        if ($d === false) $d = @gzinflate(substr($s, 2));
        if ($d === false) $d = $s;
        if (!str_contains($d, 'BT')) continue;   // not a page content stream
        preg_match_all('/\((?:\\\\.|[^\\\\)])*\)|T[*dD](?![A-Za-z])|\bTJ\b|\bET\b/s', $d, $tok);   // (string) literals and line/block breaks
        foreach ($tok[0] as $t) {
            if ($t[0] === '(') $out .= pdf_string(substr($t, 1, -1));
            else $out .= ' ';
        }
    }
    return to_utf8($out);
}

function pdf_string(string $s): string {
    // PDF string escapes: \n \r \t \b \f \( \) \\ and \ddd (octal)
    return preg_replace_callback('/\\\\(n|r|t|b|f|\(|\)|\\\\|[0-7]{1,3})/', fn($m) => match ($m[1]) {
        'n', 'r', 't' => ' ', 'b', 'f' => '', '(' => '(', ')' => ')', '\\' => '\\', default => chr(octdec($m[1])),
    }, $s);
}
