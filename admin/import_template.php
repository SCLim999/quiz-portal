<?php
require_once __DIR__ . '/../includes/auth.php';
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
