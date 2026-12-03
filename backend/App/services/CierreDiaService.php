<?php

namespace App\services;

defined("APPPATH") or die("Access denied");

use App\repositories\CierreDiaRepository;
use App\repositories\PagosAplicacionRepository;
use Core\Model;
use Jobs\models\CierreDia as JobsDao;

/**
 * Cierre de día: validación, lanzamiento del Job en segundo plano y consulta de estado.
 * El SP no confirma la bitácora hasta terminar, por eso "en ejecución" se determina con el candado del Job.
 */
class CierreDiaService
{
    const MSG_EN_EJECUCION = 'Hay un cierre de día en proceso. Espere a que termine para realizar cualquier acción.';

    /** Días que muestra el histórico: la fecha consultada y los 6 anteriores. */
    const DIAS_HISTORICO = 7;

    public static function enEjecucion(): bool
    {
        return CierreDiaJobLock::jobActivo();
    }

    /**
     * Estado del cierre de una fecha: si ya concluyó con éxito y si hay algún cierre en ejecución.
     *
     * @return array{ejecutado: bool, enEjecucion: bool}
     */
    public static function estadoCierreFecha(string $fecha): array
    {
        $repo = new CierreDiaRepository();
        $sp = $repo->getEstatusSpPorFecha($fecha);
        $ejecutado = $sp !== null
            && (int) ($sp['EN_PROCESO'] ?? 0) === 0
            && (int) ($sp['EXITO'] ?? 0) === 1;

        return [
            'ejecutado' => $ejecutado,
            'enEjecucion' => !empty($repo->validaCierreEnEjecucion()) || self::enEjecucion(),
        ];
    }

    /**
     * Histórico de la fecha consultada y los 6 días anteriores según BITACORA_CIERRE_DIARIO.
     */
    public static function historico(string $fecha): array
    {
        $fechaNorm = PagosAplicacionRepository::coerceFechaYmD($fecha);
        if ($fechaNorm === null) {
            return Model::Responde(false, 'Seleccione una fecha válida.', null, 'Fecha inválida');
        }

        $inicio = date('Y-m-d', strtotime($fechaNorm . ' -' . (self::DIAS_HISTORICO - 1) . ' days'));
        $repo = new CierreDiaRepository();
        $porFecha = [];
        foreach ($repo->getHistoricoBitacora($inicio, $fechaNorm) as $fila) {
            $porFecha[(string) ($fila['FECHA_ISO'] ?? '')] = $fila;
        }

        $dias = [];
        for ($i = 0; $i < self::DIAS_HISTORICO; $i++) {
            $dia = date('Y-m-d', strtotime($fechaNorm . ' -' . $i . ' days'));
            $fila = $porFecha[$dia] ?? null;
            $base = [
                'fecha' => $dia,
                'fechaFmt' => date('d/m/Y', strtotime($dia)),
                'consultada' => $i === 0,
            ];

            if ($fila === null) {
                $dias[] = $base + [
                    'estado' => 'pendiente',
                    'estadoTexto' => 'Pendiente de procesar',
                    'usuario' => null,
                    'inicio' => null,
                    'fin' => null,
                    'registrosCierre' => null,
                    'creditosDevengo' => null,
                    'montoDevengo' => null,
                    'mensaje' => '',
                ];
                continue;
            }

            $enProceso = (int) ($fila['EN_PROCESO'] ?? 0) === 1;
            $exito = (int) ($fila['EXITO'] ?? 0) === 1;
            if ($enProceso) {
                $estado = ['procesando', 'Procesando'];
            } elseif ($exito) {
                $estado = ['finalizado', 'Finalizado'];
            } else {
                $estado = ['error', 'Error'];
            }
            $metrica = function ($valor, $decimales = false) use ($enProceso) {
                if ($enProceso || $valor === null || $valor === '') {
                    return null;
                }
                return $decimales ? round((float) $valor, 2) : (int) $valor;
            };

            $dias[] = $base + [
                'estado' => $estado[0],
                'estadoTexto' => $estado[1],
                'usuario' => $fila['USUARIO'] ?? null,
                'inicio' => $fila['INICIO'] ?? null,
                'fin' => $fila['FIN'] ?? null,
                'registrosCierre' => $metrica($fila['CIERRE_REGISTROS'] ?? null),
                'creditosDevengo' => $metrica($fila['DEVENGO_REGISTROS'] ?? null),
                'montoDevengo' => $metrica($fila['DEVENGO_MONTO'] ?? null, true),
                'mensaje' => (string) ($fila['MENSAJE'] ?? ''),
            ];
        }

        return Model::Responde(true, 'OK', ['fecha' => $fechaNorm, 'dias' => $dias]);
    }

    /**
     * Quita el prefijo «Resultado de la validación:» y normaliza espacios de los SP.
     */
    public static function limpiarMotivo($texto): string
    {
        $texto = preg_replace('/^\s*Resultado de la validaci\S*n:\s*/iu', '', (string) $texto);
        return trim(preg_replace('/\s+/u', ' ', $texto));
    }

    /**
     * Resumen HTML del cierre (mismo contenido del correo) para la pestaña Histórico.
     */
    public static function obtenerResumenCierreDia(string $fechaYmd): array
    {
        $fechaNorm = PagosAplicacionRepository::coerceFechaYmD($fechaYmd);
        if ($fechaNorm === null) {
            return Model::Responde(false, 'Fecha no válida.');
        }

        $idProceso = (new CierreDiaRepository())->getIdProcesoCierre($fechaNorm);
        if ($idProceso === null) {
            return Model::Responde(false, 'No hay un cierre concluido para el ' . date('d/m/Y', strtotime($fechaNorm)) . '.');
        }

        try {
            $resultado = JobsDao::ResultadoCierreDia($fechaNorm, $idProceso);
            if (empty($resultado['success'])) {
                return Model::Responde(false, $resultado['mensaje'] ?? 'No se encontró el resultado del cierre.');
            }

            $datos = $resultado['datos'];
            $lineas = preg_split('/\r\n|\r|\n/', trim((string) ($datos['MENSAJE'] ?? '')));
            $datos['MENSAJE'] = end($lineas);

            return Model::Responde(true, 'OK', [
                'asunto' => 'Cierre del día ' . $datos['FECHA_CALCULO'],
                'html' => CierreDiaCorreoPresenter::plantilla($datos),
            ]);
        } catch (\Throwable $e) {
            return Model::Responde(false, 'Error al obtener el resumen de cierre.', null, $e->getMessage());
        }
    }

    /**
     * Respuesta de error para las acciones que deben bloquearse durante el cierre, o null si no hay cierre en proceso.
     */
    public static function respuestaSiEnEjecucion(): ?array
    {
        return self::enEjecucion() ? Model::Responde(false, self::MSG_EN_EJECUCION) : null;
    }

    public static function estado(): array
    {
        $ejecutando = self::enEjecucion();
        $info = $ejecutando ? CierreDiaJobLock::leerInfo() : [];

        $repo = new CierreDiaRepository();
        $ultimo = $repo->ultimoCierreExitoso();
        $sugerida = $ultimo ? date('Y-m-d', strtotime($ultimo . ' +1 day')) : date('Y-m-d', strtotime('-1 day'));
        if ($sugerida > date('Y-m-d')) {
            $sugerida = date('Y-m-d');
        }

        return Model::Responde(true, 'Estado del cierre', [
            'ejecutando' => $ejecutando,
            'fecha' => $info['fecha'] ?? null,
            'usuario' => $info['usuario'] ?? null,
            'inicio' => $info['inicio'] ?? null,
            'segundos' => isset($info['inicio_ts']) ? max(0, time() - (int) $info['inicio_ts']) : 0,
            'tiempo_estimado' => $repo->tiempoEstimado(),
            'ultimo_cierre' => $ultimo,
            'fecha_sugerida' => $sugerida,
        ]);
    }

    /**
     * Si el cierre ya fue ejecutado responde success con yaEjecutado; solo ADMIN puede regenerar.
     */
    public static function validacionPrevia(string $fecha, string $perfil = ''): array
    {
        $fecha = trim($fecha);
        $dt = \DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$dt || $dt->format('Y-m-d') !== $fecha) {
            return Model::Responde(false, 'Indique una fecha de cierre válida.');
        }
        if ($fecha > date('Y-m-d')) {
            return Model::Responde(false, 'No es posible procesar el cierre de una fecha futura.');
        }
        if (self::enEjecucion()) {
            return Model::Responde(false, 'Ya hay un proceso de cierre de día en ejecución, no es posible iniciar otro.');
        }

        $repo = new CierreDiaRepository();
        $enEjecucion = $repo->validaCierreEnEjecucion();
        if (!empty($enEjecucion)) {
            return Model::Responde(
                false,
                "Ya hay un proceso de cierre de día en ejecución, no es posible iniciar otro (cierre del {$enEjecucion['FECHA_CIERRE']} iniciado por {$enEjecucion['USUARIO']} el {$enEjecucion['INICIO']}).",
                $enEjecucion
            );
        }

        $yaEjecutado = $repo->cierreYaEjecutado($fecha);
        $puedeRegenerar = $yaEjecutado && stripos($perfil, 'ADMIN') !== false;

        return Model::Responde(true, $yaEjecutado ? 'El cierre de ese día ya fue ejecutado.' : 'Validación correcta.', array_merge(
            [
                'fecha' => $fecha,
                'fecha_fmt' => $dt->format('d/m/Y'),
                'yaEjecutado' => $yaEjecutado,
                'puedeRegenerar' => $puedeRegenerar,
            ],
            $repo->pagosRegistrados($fecha)
        ));
    }

    public static function procesar(string $fecha, string $usuario, string $perfil = '', bool $regenerar = false): array
    {
        $usuario = trim($usuario);
        if ($usuario === '') {
            return Model::Responde(false, 'No se identificó al usuario que procesa el cierre.');
        }

        $jobScript = realpath(dirname(__DIR__, 2) . '/Jobs/controllers/CierreDia.php');
        if ($jobScript === false) {
            return Model::Responde(false, 'No se encontró el Job de cierre de día. No se inició el proceso.');
        }

        $phpBin = self::resolverBinarioPhp();
        if ($phpBin === '') {
            return Model::Responde(false, 'No se encontró el intérprete PHP para lanzar el Job. No se inició el proceso.');
        }

        $lanzamiento = CierreDiaJobLock::adquirirLanzamiento();
        if ($lanzamiento === null) {
            return Model::Responde(false, 'Ya hay un proceso de cierre de día en ejecución, no es posible iniciar otro.');
        }

        try {
            $previa = self::validacionPrevia($fecha, $perfil);
            if (empty($previa['success'])) {
                return $previa;
            }
            if (!empty($previa['datos']['yaEjecutado'])) {
                if (!$regenerar) {
                    return Model::Responde(false, 'El cierre de ese día ya fue ejecutado. No es posible iniciarlo de nuevo.');
                }
                if (empty($previa['datos']['puedeRegenerar'])) {
                    return Model::Responde(false, 'No tiene permisos para regenerar el cierre de ese día.');
                }
            } else {
                $regenerar = false;
            }

            ignore_user_abort(true);
            CierreDiaJobLock::guardarInfo([
                'fecha' => $fecha,
                'usuario' => $usuario,
                'inicio' => date('d/m/Y H:i:s'),
                'inicio_ts' => time(),
            ]);
            if (!self::lanzarJob($phpBin, $jobScript, $fecha, $usuario, $regenerar)) {
                return Model::Responde(false, 'No fue posible iniciar el Job de cierre de día. Intente de nuevo.');
            }

            // El Job toma el candado antes de invocar el SP: si no lo hace, murió al arrancar.
            if (!CierreDiaJobLock::esperarHastaActivo(15)) {
                return Model::Responde(
                    false,
                    'El proceso de cierre no arrancó y el procedimiento no se ejecutó. Intente de nuevo; si persiste, avise a sistemas.',
                    null,
                    self::salidaArranqueJob() ?: null
                );
            }

            return Model::Responde(true, 'El cierre de día se ha iniciado. Al finalizar se enviará el correo con el resultado.', [
                'fecha' => $fecha,
                'usuario' => $usuario,
                'regenerar' => $regenerar ? 1 : 0,
            ]);
        } finally {
            CierreDiaJobLock::liberarLanzamiento($lanzamiento);
        }
    }

    /**
     * Resultado del último intento del cierre para la fecha (se consulta al terminar el Job).
     */
    public static function resultado(string $fecha): array
    {
        if (self::enEjecucion()) {
            return Model::Responde(true, 'En proceso', ['en_proceso' => true]);
        }

        $r = (new CierreDiaRepository())->estatusPorFecha(trim($fecha));
        if ($r === null) {
            return Model::Responde(false, 'No se encontró registro del cierre en bitácora.', null, self::salidaArranqueJob() ?: null);
        }

        $lineas = preg_split('/\r\n|\r|\n/', trim((string) ($r['MENSAJE'] ?? '')));
        return Model::Responde(true, 'Resultado del cierre', [
            'en_proceso' => false,
            'exito' => (int) $r['EXITO'] === 1,
            'usuario' => $r['USUARIO'],
            'inicio' => $r['INICIO'],
            'fin' => $r['FIN'],
            'mensaje' => preg_replace('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2} - /', '', (string) end($lineas)),
        ]);
    }

    /**
     * Solo el ejecutable CLI: PHP_BINARY con mod_php apunta a httpd.exe y el Job no correría.
     */
    private static function resolverBinarioPhp(): string
    {
        $nombre = PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php';
        $candidatos = [];

        if (PHP_SAPI === 'cli' && PHP_BINARY !== '') {
            $candidatos[] = PHP_BINARY;
        }

        $pistas = [];
        $iniCargado = php_ini_loaded_file();
        if ($iniCargado) {
            $pistas[] = dirname($iniCargado);
        }
        if (PHP_BINARY !== '') {
            $pistas[] = dirname(PHP_BINARY);
        }
        if (PHP_BINDIR !== '') {
            $pistas[] = PHP_BINDIR;
        }
        foreach ($pistas as $dir) {
            $candidatos[] = $dir . DIRECTORY_SEPARATOR . $nombre;
            // XAMPP: el CLI vive en <raíz>\php y el servidor en <raíz>\apache\bin
            $candidatos[] = dirname($dir) . DIRECTORY_SEPARATOR . 'php' . DIRECTORY_SEPARATOR . $nombre;
            $candidatos[] = dirname($dir, 2) . DIRECTORY_SEPARATOR . 'php' . DIRECTORY_SEPARATOR . $nombre;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $candidatos[] = 'C:\\xampp\\php\\php.exe';
        } else {
            $candidatos[] = '/usr/bin/php';
            $candidatos[] = '/usr/local/bin/php';
        }

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            $dir = trim($dir);
            if ($dir !== '') {
                $candidatos[] = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $nombre;
            }
        }

        foreach ($candidatos as $bin) {
            if (is_file($bin) && preg_replace('/\.exe$/i', '', strtolower(basename($bin))) === 'php') {
                return $bin;
            }
        }

        return '';
    }

    private static function lanzarJob(string $phpBin, string $jobScript, string $fecha, string $usuario, bool $regenerar): bool
    {
        $salida = CierreDiaJobLock::archivoSalidaJob();
        @unlink($salida);

        $argumentos = escapeshellarg($phpBin) . ' '
            . escapeshellarg($jobScript) . ' '
            . escapeshellarg('CierreDia') . ' '
            . escapeshellarg($fecha) . ' '
            . escapeshellarg($usuario) . ' '
            . escapeshellarg($regenerar ? '1' : '0');

        if (PHP_OS_FAMILY === 'Windows') {
            $handle = @popen('start /B "" ' . $argumentos . ' > ' . escapeshellarg($salida) . ' 2>&1', 'r');
            if (!is_resource($handle)) {
                return false;
            }
            pclose($handle);
            return true;
        }

        $out = [];
        $code = 1;
        @exec('nohup ' . $argumentos . ' > ' . escapeshellarg($salida) . ' 2>&1 & echo $!', $out, $code);
        $pid = isset($out[0]) ? trim((string) $out[0]) : '';
        return $code === 0 && ctype_digit($pid);
    }

    private static function salidaArranqueJob(): string
    {
        $archivo = CierreDiaJobLock::archivoSalidaJob();
        if (!is_file($archivo)) {
            return '';
        }
        $contenido = @file_get_contents($archivo, false, null, max(0, filesize($archivo) - 2048));
        return is_string($contenido) ? trim($contenido) : '';
    }
}
