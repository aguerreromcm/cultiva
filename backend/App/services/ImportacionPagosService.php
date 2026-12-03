<?php

namespace App\services;

defined("APPPATH") or die("Access denied");

use App\repositories\ImportacionPagosRepository;
use Core\Database;
use Core\Model;

/**
 * Lógica de negocio: importación de layouts de corresponsales a PAGOSDIA.
 */
class ImportacionPagosService
{
    /**
     * Previsualiza el archivo sin insertar en base de datos.
     *
     * @return array Respuesta Model::Responde
     */
    public static function previsualizar(string $rutaTmp, string $nombreArchivo, string $corresponsal): array
    {
        $repo = new ImportacionPagosRepository();

        if ($repo->archivoYaImportado($nombreArchivo)) {
            return Model::Responde(false, 'Este archivo ya fue importado anteriormente: ' . $nombreArchivo, null, 'Archivo duplicado');
        }

        if ($repo->cuentaCorresponsal($corresponsal) === null) {
            return Model::Responde(false, 'No se encontró la cuenta bancaria del corresponsal ' . strtoupper($corresponsal) . '.');
        }

        $parseo = ImportacionPagosParser::parsear($rutaTmp, $nombreArchivo, $corresponsal);
        if (empty($parseo['success'])) {
            return Model::Responde(false, $parseo['mensaje'] ?? 'Error al leer el archivo.', null, $parseo['error'] ?? null);
        }

        $filas = self::enriquecerFilas($parseo['datos'] ?? [], $corresponsal);
        $filas = self::marcarDuplicados($filas);

        $incidencias = 0;
        $duplicados = 0;
        foreach ($filas as $f) {
            if (!empty($f['DUPLICADO'])) {
                $duplicados++;
            }
            if (!empty($f['INCIDENCIA'])) {
                $incidencias++;
            }
        }

        if ($duplicados > 0 && $duplicados === count($filas)) {
            return Model::Responde(false,
                'Estos pagos ya fueron importados anteriormente (aunque el archivo tenga otro nombre). '
                . 'Revise el historial de importaciones.',
                [
                    'archivo' => $nombreArchivo,
                    'corresponsal' => strtoupper($corresponsal),
                    'total' => count($filas),
                    'incidencias' => $incidencias,
                    'duplicados' => $duplicados,
                    'filas' => $filas,
                ],
                'Pagos duplicados'
            );
        }

        return Model::Responde(true, 'Vista previa generada.', [
            'archivo' => $nombreArchivo,
            'corresponsal' => strtoupper($corresponsal),
            'total' => count($filas),
            'incidencias' => $incidencias,
            'duplicados' => $duplicados,
            'filas' => $filas,
        ]);
    }

    /**
     * Confirma e inserta los pagos en PAGOSDIA.
     *
     * @return array Respuesta Model::Responde
     */
    public static function confirmarImportacion(
        string $rutaTmp,
        string $nombreArchivo,
        string $corresponsal,
        string $usuario
    ): array {
        $repo = new ImportacionPagosRepository();

        if ($repo->archivoYaImportado($nombreArchivo)) {
            return Model::Responde(false, 'Este archivo ya fue importado anteriormente.', null, 'Archivo duplicado');
        }

        $cdgcb = $repo->cuentaCorresponsal($corresponsal);
        if ($cdgcb === null) {
            return Model::Responde(false, 'No se encontró la cuenta bancaria del corresponsal ' . strtoupper($corresponsal) . '.');
        }

        $parseo = ImportacionPagosParser::parsear($rutaTmp, $nombreArchivo, $corresponsal);
        if (empty($parseo['success'])) {
            return Model::Responde(false, $parseo['mensaje'] ?? 'Error al leer el archivo.', null, $parseo['error'] ?? null);
        }

        $filas = self::enriquecerFilas($parseo['datos'] ?? [], $corresponsal);
        if (empty($filas)) {
            return Model::Responde(false, 'No hay registros para importar.');
        }

        $filas = self::marcarDuplicados($filas);
        $duplicados = 0;
        foreach ($filas as $f) {
            if (!empty($f['DUPLICADO'])) {
                $duplicados++;
            }
        }
        if ($duplicados > 0) {
            return Model::Responde(false,
                "No se puede importar: {$duplicados} pago(s) ya existen en el sistema (misma fecha, referencia y monto). "
                . 'Puede que el archivo ya se haya cargado con otro nombre.',
                ['duplicados' => $duplicados, 'total' => count($filas)],
                'Pagos duplicados'
            );
        }

        $idLote = $repo->siguienteIdLoteImportacion();
        $db = new Database();
        if ($db->db_activa === null) {
            return Model::Responde(false, 'No hay conexión a la base de datos.');
        }

        $insertados = 0;
        $incidencias = 0;

        try {
            $db->IniciaTransaccion();

            foreach ($filas as $fila) {
                $pago = [
                    'CDGNS' => $fila['CDGNS'],
                    'CICLO' => $fila['CICLO'],
                    'FECHA' => $fila['FECHA'],
                    'MONTO' => $fila['MONTO'],
                    'TIPO' => $fila['TIPO'] ?? 'P',
                    'CDGPE' => $usuario,
                    'CDGOCPE' => $fila['CDGOCPE'] ?? ' ',
                    'REFERENCIA' => $fila['REFERENCIA'],
                    'REFERENCIA_ORIGINAL' => $fila['REFERENCIA_ORIGINAL'] ?? $fila['REFERENCIA'],
                    'ARCHIVO' => $nombreArchivo,
                    'ID_LOTE_IMPORTACION' => $idLote,
                    'INCIDENCIA' => !empty($fila['INCIDENCIA']) ? 1 : 0,
                    'CDGCB' => $cdgcb,
                ];

                if (!$repo->insertarPago($pago, $db)) {
                    $db->CancelaTransaccion();
                    return Model::Responde(false,
                        'Error al insertar el pago de la línea ' . ($fila['LINEA'] ?? '?') . '. No se importó ningún registro.',
                        null,
                        'Error de inserción'
                    );
                }

                $insertados++;
                if (!empty($fila['INCIDENCIA'])) {
                    $incidencias++;
                }
            }

            $db->ConfirmaTransaccion();
        } catch (\Throwable $e) {
            $db->CancelaTransaccion();
            return Model::Responde(false, 'Error al importar pagos.', null, $e->getMessage());
        }

        $mensaje = "Se importaron {$insertados} pagos correctamente.";
        if ($incidencias > 0) {
            $mensaje .= " {$incidencias} registro(s) requieren revisión (referencia no identificada).";
        }

        return Model::Responde(true, $mensaje, [
            'insertados' => $insertados,
            'incidencias' => $incidencias,
            'id_lote_importacion' => $idLote,
            'archivo' => $nombreArchivo,
        ]);
    }

    /**
     * @return array Respuesta Model::Responde
     */
    public static function listarIncidencias(?string $fechaDesde = null, ?string $fechaHasta = null): array
    {
        $repo = new ImportacionPagosRepository();
        return Model::Responde(true, 'OK', $repo->listarIncidencias($fechaDesde, $fechaHasta));
    }

    /**
     * @return array Respuesta Model::Responde
     */
    public static function listarHistorial(): array
    {
        $repo = new ImportacionPagosRepository();
        return Model::Responde(true, 'OK', $repo->listarImportaciones());
    }

    /**
     * Pagos de los archivos seleccionados para el reporte de exportación.
     * Cada lote viene como "archivo|id_lote" (el id puede ir vacío).
     *
     * @param list<string> $lotes
     * @return array<int, array<string, mixed>>
     */
    public static function pagosExportacion(array $lotes): array
    {
        $seleccion = [];
        foreach ($lotes as $lote) {
            $lote = trim((string) $lote);
            $pos = strrpos($lote, '|');
            $archivo = trim($pos === false ? $lote : substr($lote, 0, $pos));
            $idLote = $pos === false ? '' : trim(substr($lote, $pos + 1));
            if ($archivo === '') {
                continue;
            }
            $seleccion[$archivo . '|' . $idLote] = [
                'archivo' => $archivo,
                'id_lote' => ctype_digit($idLote) ? (int) $idLote : null,
            ];
        }

        $repo = new ImportacionPagosRepository();
        return $repo->listarPagosExportacion(array_values($seleccion));
    }

    /**
     * @return array Respuesta Model::Responde
     */
    public static function detalleImportacion(array $datos): array
    {
        $archivo = trim((string) ($datos['archivo'] ?? ''));
        $idLote = $datos['id_lote_importacion'] ?? ($datos['id_importacion'] ?? null);
        if ($archivo === '') {
            return Model::Responde(false, 'Archivo requerido.');
        }

        $repo = new ImportacionPagosRepository();
        $filas = $repo->listarDetalleImportacion($archivo, $idLote);
        return Model::Responde(true, 'OK', [
            'archivo' => $archivo,
            'id_lote_importacion' => $idLote,
            'registros' => $filas,
            'total' => count($filas),
        ]);
    }

    /**
     * Elimina un archivo importado si ningún pago fue procesado en cierre.
     *
     * @return array Respuesta Model::Responde
     */
    public static function eliminarImportacion(array $datos): array
    {
        $archivo = trim((string) ($datos['archivo'] ?? ''));
        $idLote = $datos['id_lote_importacion'] ?? ($datos['id_importacion'] ?? null);
        if ($archivo === '') {
            return Model::Responde(false, 'Archivo requerido.');
        }

        $repo = new ImportacionPagosRepository();
        $resultado = $repo->eliminarLoteImportacion($archivo, $idLote);
        if (empty($resultado['ok'])) {
            return Model::Responde(false, $resultado['mensaje'] ?? 'No se pudo eliminar.');
        }

        return Model::Responde(true, $resultado['mensaje'], [
            'eliminados' => $resultado['eliminados'] ?? 0,
            'archivo' => $archivo,
            'id_lote_importacion' => $idLote,
        ]);
    }

    /**
     * Corrige un pago con incidencia asignando crédito y ciclo validados.
     *
     * @return array Respuesta Model::Responde
     */
    public static function corregirIncidencia(array $datos): array
    {
        $fecha = trim((string) ($datos['fecha'] ?? ''));
        $secuencia = trim((string) ($datos['secuencia'] ?? ''));
        $credito = str_pad(preg_replace('/\D/', '', (string) ($datos['credito'] ?? '')), 6, '0', STR_PAD_LEFT);
        $ciclo = ImportacionPagosRepository::normalizarCiclo((string) ($datos['ciclo'] ?? ''));
        $usuario = trim((string) ($datos['usuario'] ?? ''));
        $tipoRegistro = strtoupper(trim((string) ($datos['tipo_registro'] ?? 'P')));

        if ($fecha === '' || $secuencia === '' || $credito === '' || $ciclo === '') {
            return Model::Responde(false, 'Fecha, secuencia, crédito y ciclo son obligatorios.');
        }
        
        $repo = new ImportacionPagosRepository();
        $estado = $repo->estadoPago($fecha, $secuencia);
        if ($estado === null) {
            return Model::Responde(false, 'El registro no existe.');
        }
        if ($estado['PROCESADO'] === 1) {
            return Model::Responde(false, 'La incidencia ya fue procesada en el cierre y no se puede corregir.');
        }
        if ($estado['INCIDENCIA'] !== 1) {
            return Model::Responde(false, 'El registro ya no es una incidencia.');
        }

        $prn = $repo->validarCreditoCicloEntregado($credito, $ciclo);
        if ($prn === null) {
            return Model::Responde(false, 'No existe un crédito entregado con los datos proporcionados.');
        }

        $cdgtpc = trim((string) ($prn['CDGTPC'] ?? ''));
        if ($cdgtpc === '') {
            return Model::Responde(false, 'El crédito no tiene tipo de producto (CDGTPC) para generar la referencia.');
        }

        $referencia = $repo->generarReferencia($credito, $cdgtpc, $tipoRegistro);
        if ($referencia === null) {
            return Model::Responde(false, 'No se pudo generar la referencia de pago.');
        }

        $cdgocpe = trim((string) ($prn['CDGOCPE'] ?? ' '));
        if (!$repo->corregirIncidencia($fecha, $secuencia, $credito, $ciclo, $referencia, $cdgocpe, $tipoRegistro, $usuario)) {
            return Model::Responde(false, 'No se pudo actualizar el registro.');
        }

        return Model::Responde(true, 'Incidencia corregida correctamente.', [
            'credito' => $credito,
            'ciclo' => $ciclo,
            'cdgtpc' => $cdgtpc,
            'referencia' => $referencia,
        ]);
    }

    /**
     * Nombre del grupo asociado al crédito capturado en la corrección de incidencias.
     */
    public static function consultarGrupoPorCredito(string $credito): array
    {
        $credito = str_pad(preg_replace('/\D/', '', $credito), 6, '0', STR_PAD_LEFT);
        if ($credito === '' || $credito === '000000' || strlen($credito) !== 6) {
            return Model::Responde(false, 'Ingrese un número de crédito de 6 dígitos.');
        }

        $repo = new ImportacionPagosRepository();
        $grupo = $repo->obtenerGrupoPorCredito($credito);
        if ($grupo === null || ($grupo['NOMBRE'] ?? '') === '') {
            return Model::Responde(false, 'No se encontró el nombre del grupo para el crédito ' . $credito . '.');
        }

        return Model::Responde(true, 'Grupo encontrado.', $grupo);
    }

    /**
     * Coincidencias de crédito/grupo por nombre (para apoyar la corrección de incidencias).
     */
    public static function buscarGruposPorNombre(string $nombre): array
    {
        $nombre = trim($nombre);
        if (mb_strlen($nombre) < 2) {
            return Model::Responde(false, 'Capture al menos 2 caracteres del nombre del grupo.');
        }

        $repo = new ImportacionPagosRepository();
        $filas = $repo->buscarGruposPorNombre($nombre);
        if ($filas === []) {
            return Model::Responde(false, 'No se encontraron grupos con ese nombre.');
        }

        return Model::Responde(true, 'Se encontraron ' . count($filas) . ' coincidencia(s).', [
            'filas' => $filas,
            'total' => count($filas),
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $filas
     * @return array<int, array<string, mixed>>
     */
    private static function enriquecerFilas(array $filas, string $corresponsal): array
    {
        $repo = new ImportacionPagosRepository();
        $corresponsal = strtoupper(trim($corresponsal));
        $esPaycash = in_array($corresponsal, [
            ImportacionPagosParser::CORRESPONSAL_PAYCASH,
            ImportacionPagosParser::CORRESPONSAL_BANCOPPEL,
        ], true);

        $resultado = [];
        foreach ($filas as $fila) {
            $refOriginal = (string) ($fila['REFERENCIA_ORIGINAL'] ?? '');
            $incidencia = false;
            $motivo = '';
            $credito = null;
            $ciclo = null;
            $referencia = null;

            if ($esPaycash) {
                $refNorm = ImportacionPagosParser::normalizarReferenciaPaycash($refOriginal);
                $esTransferencia = $corresponsal === ImportacionPagosParser::CORRESPONSAL_BANCOPPEL
                    && ImportacionPagosParser::esReferenciaTransferencia($refOriginal);

                if ($esTransferencia || !ImportacionPagosParser::referenciaPaycashValida($refNorm)) {
                    $credito = '000000';
                    $ciclo = '00';
                    $referencia = $refOriginal;
                    $incidencia = true;
                    $motivo = $esTransferencia
                        ? 'Transferencia sin referencia de crédito; se debe identificar y corregir manualmente.'
                        : 'Referencia inválida (debe ser 10 caracteres e iniciar con P, C, 0 o 1).';
                } else {
                    $credito = ImportacionPagosParser::extraerCredito($corresponsal, $refNorm);
                    $referencia = $refNorm;
                }
            } else {
                $credito = ImportacionPagosParser::extraerCredito($corresponsal, $refOriginal);
                $referencia = preg_replace('/\s+.*$/', '', $refOriginal);
            }

            $cdgocpe = ' ';
            if ($credito !== null && $credito !== '000000') {
                $prn = $repo->obtenerCicloEntregado($credito);
                if ($prn === null) {
                    $credito = '000000';
                    $ciclo = '00';
                    $incidencia = true;
                    $motivo = $motivo !== '' ? $motivo : 'No se encontró un crédito entregado con esos datos.';
                } else {
                    $ciclo = (string) $prn['CICLO'];
                    $cdgocpe = trim((string) ($prn['CDGOCPE'] ?? ' '));
                }
            }

            if (!isset($ciclo)) {
                if ($credito === null || $credito === '000000') {
                    $credito = '000000';
                    $ciclo = '00';
                    $incidencia = true;
                    $motivo = $motivo !== '' ? $motivo : 'No se pudo extraer el número de crédito.';
                }
            }

            $resultado[] = array_merge($fila, [
                'CDGNS' => $credito ?? '000000',
                'CICLO' => $ciclo ?? '00',
                'CDGOCPE' => $cdgocpe,
                'REFERENCIA' => $referencia ?? $refOriginal,
                'TIPO' => $incidencia ? 'P' : ImportacionPagosParser::tipoMovimiento($corresponsal, $referencia ?? $refOriginal),
                'INCIDENCIA' => $incidencia ? 1 : 0,
                'MOTIVO_INCIDENCIA' => $motivo,
                'FECHA_FMT' => isset($fila['FECHA']) ? date('d/m/Y', strtotime($fila['FECHA'])) : '',
            ]);
        }

        return $resultado;
    }

    /**
     * Marca filas que ya existen en PAGOSDIA (fecha + referencia + monto).
     *
     * @param array<int, array<string, mixed>> $filas
     * @return array<int, array<string, mixed>>
     */
    private static function marcarDuplicados(array $filas): array
    {
        if (empty($filas)) {
            return $filas;
        }

        $fechas = [];
        foreach ($filas as $f) {
            $fecha = trim((string) ($f['FECHA'] ?? ''));
            if ($fecha !== '') {
                $fechas[$fecha] = true;
            }
        }
        if (empty($fechas)) {
            return $filas;
        }

        $listaFechas = array_keys($fechas);
        sort($listaFechas);
        $repo = new ImportacionPagosRepository();
        $existentes = $repo->clavesPagosExistentes($listaFechas[0], $listaFechas[count($listaFechas) - 1]);

        foreach ($filas as &$fila) {
            $clave = ImportacionPagosRepository::clavePago(
                (string) ($fila['FECHA'] ?? ''),
                (string) ($fila['REFERENCIA'] ?? ''),
                $fila['MONTO'] ?? 0
            );
            $duplicado = $clave !== '' && isset($existentes[$clave]);
            $fila['DUPLICADO'] = $duplicado ? 1 : 0;
            if ($duplicado) {
                $archivoOrigen = trim((string) $existentes[$clave]);
                $motivoDup = 'Ya existe en el sistema (misma fecha, referencia y monto)';
                if ($archivoOrigen !== '') {
                    $motivoDup .= '. Archivo previo: ' . $archivoOrigen;
                }
                $fila['MOTIVO_INCIDENCIA'] = trim((string) ($fila['MOTIVO_INCIDENCIA'] ?? '')) !== ''
                    ? $fila['MOTIVO_INCIDENCIA']
                    : $motivoDup;
                // Conservamos motivo de incidencia si ya había uno; el estatus UI prioriza DUPLICADO.
                $fila['MOTIVO_DUPLICADO'] = $motivoDup;
            }
        }
        unset($fila);

        return $filas;
    }
}
