<?php

// Retroalimentación del CI: publica cada prueba fallida del reporte JUnit de PHPUnit
// como anotación de GitHub Actions (visible en el resumen de la ejecución, sin abrir el log).
// Uso: php scripts/fallos-junit.php build/junit.xml

$archivo = $argv[1] ?? 'build/junit.xml';

if (! is_file($archivo)) {
    fwrite(STDERR, "No existe el reporte JUnit: {$archivo}\n");
    exit(0);
}

$fallos = 0;

foreach (simplexml_load_file($archivo)->xpath('//testcase[failure or error]') as $caso) {
    $detalle = $caso->failure ?? $caso->error;
    $mensaje = preg_replace('/\s+/', ' ', trim((string) $detalle));
    $ruta = preg_replace('#^.*?(tests/)#', '$1', (string) $caso['file']);
    $linea = (int) $caso['line'];

    printf(
        "::error file=%s,line=%d,title=%s::%s\n",
        $ruta,
        $linea,
        // En las propiedades de la anotación "::" y "," tienen significado: se reemplazan.
        str_replace([':', ','], ['.', '%2C'], $caso['class'].' > '.$caso['name']),
        substr($mensaje, 0, 900)
    );
    $fallos++;
}

echo "Pruebas fallidas publicadas: {$fallos}\n";
