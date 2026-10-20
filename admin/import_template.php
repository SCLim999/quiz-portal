<?php
require_once __DIR__ . '/../includes/auth.php';

// Say which upload is missing instead of a blank error page.
foreach (['import.php', 'zipfile.php'] as $needed) {
    if (!is_file(__DIR__ . '/../includes/' . $needed)) {
        http_response_code(500);
        die('The file includes/' . $needed . ' is missing on the server. Upload it from the upload folder and try again.');
    }
}
require_once __DIR__ . '/../includes/import.php';

require_admin();

if (($_GET['type'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="quiz-questions-template.csv"');
    echo import_template_csv();
} else {
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="quiz-questions-template.docx"');
    echo import_template_docx();
}
