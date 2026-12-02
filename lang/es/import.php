<?php

return [
    'title' => 'Importar alumnos',
    'intro' => 'Suba un archivo CSV o Excel. Verá una vista previa con la validación de cada fila; no se guarda nada hasta que confirme.',
    'columns_hint' => 'Columnas requeridas en la primera fila: código, nombres, apellidos, grado (también se aceptan en inglés). Si el código ya existe, se actualizan sus datos.',
    'file' => 'Archivo',
    'preview' => 'Ver vista previa',
    'unreadable' => 'No se pudo leer el archivo. Use CSV (UTF-8, separado por coma o punto y coma) o Excel.',
    'missing_columns' => 'Faltan columnas: se requieren código, nombres, apellidos y grado.',
    'required' => 'Falta :field.',
    'bad_code' => 'Código inválido (letras, números, guion).',
    'duplicate' => 'Código repetido (fila :line).',
    'summary' => '{1} :count fila|[0,*] :count filas',
    'errors' => '{0} sin errores|{1} :count con error|[2,*] :count con errores',
    'truncated' => 'solo se leen las primeras 2000 filas',
    'confirm' => '{1} Importar :count alumno|[0,*] Importar :count alumnos',
    'expired' => 'La vista previa expiró o tenía errores. Vuelva a subir el archivo.',
    'done' => 'Importación terminada: :created creados, :updated actualizados.',
    'line' => 'Fila',
    'result' => 'Resultado',
    'columns' => ['code' => 'Código', 'first_names' => 'Nombres', 'last_names' => 'Apellidos', 'grade' => 'Grado'],
    'actions' => ['create' => 'Se creará', 'update' => 'Se actualizará'],
];
