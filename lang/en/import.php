<?php

return [
    'title' => 'Import students',
    'intro' => 'Upload a CSV or Excel file. You will see a preview with each row validated; nothing is saved until you confirm.',
    'columns_hint' => 'Required columns in the first row: code, first_names, last_names, grade (Spanish headers are accepted too). An existing code updates that student.',
    'file' => 'File',
    'preview' => 'Preview',
    'unreadable' => 'The file could not be read. Use CSV (UTF-8, comma or semicolon) or Excel.',
    'missing_columns' => 'Missing columns: code, first names, last names and grade are required.',
    'required' => ':field is missing.',
    'bad_code' => 'Invalid code (letters, digits, dash).',
    'duplicate' => 'Repeated code (row :line).',
    'summary' => '{1} :count row|[0,*] :count rows',
    'errors' => '{0} no errors|{1} :count with an error|[2,*] :count with errors',
    'truncated' => 'only the first 2000 rows are read',
    'confirm' => '{1} Import :count student|[0,*] Import :count students',
    'expired' => 'The preview expired or had errors. Upload the file again.',
    'done' => 'Import finished: :created created, :updated updated.',
    'line' => 'Row',
    'result' => 'Result',
    'columns' => ['code' => 'Code', 'first_names' => 'First names', 'last_names' => 'Last names', 'grade' => 'Grade'],
    'actions' => ['create' => 'Will be created', 'update' => 'Will be updated'],
];
