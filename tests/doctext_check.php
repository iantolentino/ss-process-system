<?php
// php tests/doctext_check.php : the PDF text reader finds words in a stream with or without a line break before "endstream".
require __DIR__ . '/../backend/bootstrap.php';
require __DIR__ . '/../backend/services/doctext.php';
$page = gzcompress('BT /F1 10 Tf 72 700 Td (Expense claim within 30 days) Tj ET');
foreach (["\n", ''] as $eol) {
    $text = pdf_text("%PDF-1.4\n1 0 obj << /Filter /FlateDecode >>\nstream\n{$page}{$eol}endstream\nendobj\n");
    assert(str_contains($text, 'Expense claim within 30 days'), 'missed text, eol=' . json_encode($eol)) or exit(1);
}
echo "ok   PDF text read with and without a line break before endstream\n";
