<?php

namespace App\repositories;

defined("APPPATH") or die("Access denied");

use Core\Database;

/**
 * Acceso a datos para importación de pagos en PAGOSDIA.
 */
class ImportacionPagosRepository
{
    public function archivoYaImportado(string $nombreArchivo): bool
    {
        $db = new Database();
        if ($db->db_activa === null) {
            return false;
        }

        $sql = <<<SQL
            SELECT COUNT(*) AS TOTAL
            FROM PAGOSDIA
            WHERE ARCHIVO = :archivo
              AND ROWNUM = 1
        SQL;

        try {
            $row = $db->queryOne($sql, ['archivo' => $nombreArchivo]);
            return isset($row['TOTAL']) && (int) $row['TOTAL'] > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Claves de pagos activos en el rango de fechas: FECHA|REFERENCIA|MONTO.
     *
     * @return array<string, string> clave => archivo origen (si existe)
     */
    public function clavesPagosExistentes(string $fechaDesde, string $fechaHasta): array
    {
        $db = new Database();
        if ($db->db_activa === null || $fechaDesde === '' || $fechaHasta === '') {
            return [];
        }

        $sql = <<<SQL
            SELECT
                TO_CHAR(FECHA, 'YYYY-MM-DD') AS FECHA,
                REFERENCIA,
                MONTO,
                ARCHIVO
            FROM PAGOSDIA
            WHERE CDGEM = 'EMPFIN'
              AND ESTATUS = 'A'
              AND TRUNC(FECHA) BETWEEN TO_DATE(:fd, 'YYYY-MM-DD') AND TO_DATE(:fh, 'YYYY-MM-DD')
              AND REFERENCIA IS NOT NULL
        SQL;

        try {
            $filas = $db->queryAll($sql, ['fd' => $fechaDesde, 'fh' => $fechaHasta]);
            if (!is_array($filas)) {
                return [];
            }

            $mapa = [];
            foreach ($filas as $f) {
                $clave = self::clavePago(
                    (string) ($f['FECHA'] ?? ''),
                    (string) ($f['REFERENCIA'] ?? ''),
                    $f['MONTO'] ?? 0
                );
                if ($clave !== '') {
                    $mapa[$clave] = (string) ($f['ARCHIVO'] ?? '');
                }
            }
            return $mapa;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function clavePago(string $fecha, string $referencia, $monto): string
    {
        $fecha = trim($fecha);
        $referencia = strtoupper(trim($referencia));
        if ($fecha === '' || $referencia === '') {
            return '';
        }
        $montoNum = round((float) $monto, 2);
        return $fecha . '|' . $referencia . '|' . number_format($montoNum, 2, '.', '');
    }

    public function siguienteIdLoteImportacion(): int
    {
        $db = new Database();
        if ($db->db_activa === null) {
            return (int) time();
        }

        $sql = 'SELECT NVL(MAX(ID_LOTE_IMPORTACION), 0) + 1 AS SIG FROM PAGOSDIA';
        try {
            $row = $db->queryOne($sql);
            $sig = (int) ($row['SIG'] ?? 0);
            return $sig > 0 ? $sig : (int) time();
        } catch (\Throwable $e) {
            return (int) time();
        }
    }

    /**
     * Cuenta bancaria (CB.CODIGO) del corresponsal según el nombre de su institución (IB.NOMBRE).
     */
    public function cuentaCorresponsal(string $corresponsal): ?string
    {
        $db = new Database();
        if ($db->db_activa === null) {
            return null;
        }

        $sql = <<<SQL
            SELECT CB.CODIGO
            FROM CB
                INNER JOIN IB ON CB.CDGIB = IB.CODIGO AND CB.CDGEM = IB.CDGEM
            WHERE CB.CDGEM = 'EMPFIN'
                AND CB.TIPO = 'D'
                AND CB.CODIGO IN ('20', '31', '64')
                AND UPPER(TRIM(IB.NOMBRE)) = :corresponsal
        SQL;

        try {
            $filas = $db->queryAll($sql, ['corresponsal' => strtoupper(trim($corresponsal))]);
            if (!is_array($filas) || count($filas) !== 1) {
                return null;
            }
            $codigo = trim((string) ($filas[0]['CODIGO'] ?? ''));
            return $codigo !== '' ? $codigo : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @deprecated Usar siguienteIdLoteImportacion() */
    public function siguienteIdImportacion(): int
    {
        return $this->siguienteIdLoteImportacion();
    }

    /**
     * Obtiene ciclo entregado (SITUACION = E); si hay varios, el menor.
     *
     * @return array{CDGNS: string, CICLO: string, CDGOCPE: string|null, CDGTPC: string|null}|null
     */
    public function obtenerCicloEntregado(string $credito): ?array
    {
        $credito = trim($credito);
        if ($credito === '' || $credito === '000000') {
            return null;
        }

        $db = new Database();
        if ($db->db_activa === null) {
            return null;
        }

        $sql = <<<SQL
            SELECT CDGNS, CICLO, CDGOCPE, CDGTPC
            FROM PRN
            WHERE CDGEM = 'EMPFIN'
              AND CDGNS = :credito
              AND SITUACION = 'E'
            ORDER BY CASE WHEN REGEXP_LIKE(CICLO, '^[0-9]+$') THEN 0 ELSE 1 END, LPAD(CICLO, 2, '0')
        SQL;

        try {
            $row = $db->queryOne($sql, ['credito' => $credito]);
            if (!is_array($row) || empty($row)) {
                return null;
            }
            $row['CICLO'] = self::normalizarCiclo((string) ($row['CICLO'] ?? ''));
            return $row;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Valida crédito y ciclo con situación Entregado.
     */
    public function validarCreditoCicloEntregado(string $credito, string $ciclo): ?array
    {
        $db = new Database();
        if ($db->db_activa === null) {
            return null;
        }

        $sql = <<<SQL
            SELECT CDGNS, CICLO, CDGOCPE, CDGTPC, SITUACION
            FROM PRN
            WHERE CDGEM = 'EMPFIN'
              AND CDGNS = :credito
              AND CICLO = :ciclo
              AND SITUACION = 'E'
        SQL;

        try {
            $row = $db->queryOne($sql, ['credito' => $credito, 'ciclo' => self::normalizarCiclo($ciclo)]);
            return is_array($row) && !empty($row) ? $row : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * El ciclo no siempre es numérico: devoluciones (D1, D2...) y reembolsos (R1, R2...).
     * Solo los numéricos se completan a dos dígitos.
     */
    public static function normalizarCiclo(string $ciclo): string
    {
        $ciclo = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $ciclo));
        return ctype_digit($ciclo) ? str_pad($ciclo, 2, '0', STR_PAD_LEFT) : $ciclo;
    }

    /**
     * Genera referencia de pago: 'P' || crédito || CDGTPC || FN_DV('P' || crédito || CDGTPC).
     * CDGTPC = tipo de producto en PRN (no el ciclo).
     */
    public function generarReferencia(string $credito, string $cdgtpc, string $clave): ?string
    {
        $db = new Database();
        if ($db->db_activa === null) {
            return null;
        }

        $credito = str_pad(preg_replace('/\D/', '', $credito), 6, '0', STR_PAD_LEFT);
        $cdgtpc = trim($cdgtpc);
        if ($cdgtpc === '') {
            return null;
        }
        if (preg_match('/^\d+$/', $cdgtpc)) {
            $cdgtpc = str_pad($cdgtpc, 2, '0', STR_PAD_LEFT);
        }

        $base = $clave . $credito . $cdgtpc;
        $sql = "SELECT :base || FN_DV(:base) AS REFERENCIA FROM DUAL";

        try {
            $row = $db->queryOne($sql, ['base' => $base]);
            $ref = isset($row['REFERENCIA']) ? trim((string) $row['REFERENCIA']) : '';
            return $ref !== '' ? $ref : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $pago
     */
    public function insertarPago(array $pago, Database $db = null): bool
    {
        if ($db === null) {
            $db = new Database();
        }
        if ($db->db_activa === null) {
            return false;
        }

        $sql = <<<SQL
            INSERT INTO PAGOSDIA (
                CDGEM, CDGNS, CICLO, SECUENCIA, FECHA, MONTO, TIPO, ESTATUS,
                FREGISTRO, CDGPE, NOMBRE, CDGOCPE, EJECUTIVO,
                REFERENCIA, REFERENCIA_ORIGINAL, ARCHIVO, ID_LOTE_IMPORTACION, INCIDENCIA, CDGCB
            ) VALUES (
                'EMPFIN',
                :cdgns,
                :ciclo,
                (SELECT NVL(MAX(SECUENCIA), 0) + 1 FROM PAGOSDIA WHERE TRUNC(FECHA) = TO_DATE(:fecha_seq, 'YYYY-MM-DD')),
                TO_DATE(:fecha, 'YYYY-MM-DD'),
                :monto,
                :tipo,
                'A',
                SYSDATE,
                :cdgpe,
                NVL((SELECT NOMBRE FROM NS WHERE CDGEM = 'EMPFIN' AND CODIGO = :cdgns_nombre), 'SIN IDENTIFICAR'),
                :cdgocpe,
                NVL((SELECT GET_NOMBRE_EMPLEADO(:cdgocpe_nom) FROM DUAL), ' '),
                :referencia,
                :referencia_original,
                :archivo,
                :id_lote,
                :incidencia,
                :cdgcb
            )
        SQL;

        $ref = (string) ($pago['REFERENCIA'] ?? '');
        $refOrig = trim((string) ($pago['REFERENCIA_ORIGINAL'] ?? ''));
        if ($refOrig === '') {
            $refOrig = $ref;
        }

        return $db->insert($sql, [
            'cdgns' => $pago['CDGNS'],
            'ciclo' => $pago['CICLO'],
            'fecha_seq' => $pago['FECHA'],
            'fecha' => $pago['FECHA'],
            'monto' => $pago['MONTO'],
            'tipo' => ($pago['TIPO'] ?? 'P') === 'G' ? 'G' : 'P',
            'cdgpe' => $pago['CDGPE'],
            'cdgns_nombre' => $pago['CDGNS'],
            'cdgocpe' => $pago['CDGOCPE'] ?? ' ',
            'cdgocpe_nom' => $pago['CDGOCPE'] ?? ' ',
            'referencia' => $ref,
            'referencia_original' => $refOrig,
            'archivo' => $pago['ARCHIVO'],
            'id_lote' => $pago['ID_LOTE_IMPORTACION'],
            'incidencia' => $pago['INCIDENCIA'] ?? 0,
            'cdgcb' => $pago['CDGCB'],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarIncidencias(?string $fechaDesde = null, ?string $fechaHasta = null): array
    {
        $db = new Database();
        if ($db->db_activa === null) {
            return [];
        }

        // Pendientes: siempre. Ya procesadas en cierre: solo si la fecha de pago es de los últimos 15 días.
        $cond = "PD.CDGEM = 'EMPFIN' AND PD.ESTATUS = 'A'
            AND (PD.INCIDENCIA = 1 OR PD.CDGNS = '000000')
            AND (
                (PD.ID_IMPORTACION IS NULL AND PD.F_IMPORTACION IS NULL)
                OR TRUNC(PD.FECHA) >= TRUNC(SYSDATE) - 15
            )";
        $params = [];

        if ($fechaDesde !== null && $fechaDesde !== '') {
            $cond .= ' AND TRUNC(PD.FECHA) >= TO_DATE(:fd, \'YYYY-MM-DD\')';
            $params['fd'] = $fechaDesde;
        }
        if ($fechaHasta !== null && $fechaHasta !== '') {
            $cond .= ' AND TRUNC(PD.FECHA) <= TO_DATE(:fh, \'YYYY-MM-DD\')';
            $params['fh'] = $fechaHasta;
        }

        $sql = <<<SQL
            SELECT
                PD.SECUENCIA,
                TO_CHAR(PD.FECHA, 'YYYY-MM-DD') AS FECHA,
                TO_CHAR(PD.FECHA, 'DD/MM/YYYY') AS FECHA_FMT,
                PD.CDGNS,
                PD.CICLO,
                PD.MONTO,
                PD.REFERENCIA,
                PD.ARCHIVO,
                PD.ID_LOTE_IMPORTACION,
                CASE WHEN PD.ID_IMPORTACION IS NOT NULL OR PD.F_IMPORTACION IS NOT NULL THEN 1 ELSE 0 END AS PROCESADO
            FROM PAGOSDIA PD
            WHERE {$cond}
            ORDER BY PD.FECHA DESC, PD.SECUENCIA DESC
        SQL;

        try {
            $filas = $db->queryAll($sql, $params);
            return is_array($filas) ? $filas : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarDetalleImportacion(?string $archivo, $idLote = null): array
    {
        $archivo = trim((string) $archivo);
        if ($archivo === '') {
            return [];
        }

        $db = new Database();
        if ($db->db_activa === null) {
            return [];
        }

        $params = ['archivo' => $archivo];
        $condId = '';
        if ($idLote !== null && $idLote !== '') {
            $condId = ' AND ID_LOTE_IMPORTACION = :id_lote';
            $params['id_lote'] = (int) $idLote;
        }

        $sql = <<<SQL
            SELECT
                SECUENCIA,
                TO_CHAR(FECHA, 'YYYY-MM-DD') AS FECHA,
                TO_CHAR(FECHA, 'DD/MM/YYYY') AS FECHA_FMT,
                CDGNS,
                CICLO,
                MONTO,
                REFERENCIA,
                REFERENCIA_ORIGINAL,
                NVL(INCIDENCIA, 0) AS INCIDENCIA,
                ARCHIVO,
                ID_LOTE_IMPORTACION,
                ID_IMPORTACION,
                F_IMPORTACION,
                CDGPE_CORRIGE,
                TO_CHAR(F_CORRIGE_REF, 'DD/MM/YYYY HH24:MI:SS') AS F_CORRIGE_REF_FMT
            FROM PAGOSDIA
            WHERE CDGEM = 'EMPFIN'
              AND ESTATUS = 'A'
              AND ARCHIVO = :archivo
              {$condId}
            ORDER BY SECUENCIA
        SQL;

        try {
            $filas = $db->queryAll($sql, $params);
            return is_array($filas) ? $filas : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarImportaciones(): array
    {
        $db = new Database();
        if ($db->db_activa === null) {
            return [];
        }

        // Lotes cargados en los últimos 15 días (FREGISTRO = momento de carga).
        $lotesRecientes = <<<SQL
            SELECT ARCHIVO, ID_LOTE_IMPORTACION
            FROM PAGOSDIA
            WHERE ARCHIVO IS NOT NULL
            GROUP BY ARCHIVO, ID_LOTE_IMPORTACION
            HAVING MAX(FREGISTRO) >= TRUNC(SYSDATE) - 15
        SQL;

        // FECHA_CARGA = momento de carga (FREGISTRO). No confundir con F_IMPORTACION del cierre.
        $sql = <<<SQL
            SELECT
                PD.ARCHIVO,
                PD.ID_LOTE_IMPORTACION,
                MAX(PD.CDGCB) AS CDGCB,
                MAX(IB.NOMBRE) AS CORRESPONSAL,
                MIN(TO_CHAR(PD.FECHA, 'DD/MM/YYYY')) AS FECHA_PAGO,
                COUNT(DISTINCT TRUNC(PD.FECHA)) AS NUM_FECHAS,
                COUNT(*) AS REGISTROS,
                SUM(PD.MONTO) AS MONTO_TOTAL,
                SUM(CASE WHEN PD.INCIDENCIA = 1 THEN 1 ELSE 0 END) AS INCIDENCIAS,
                MIN(TO_CHAR(PD.FREGISTRO, 'DD/MM/YYYY HH24:MI:SS')) AS FECHA_CARGA,
                SUM(CASE
                    WHEN PD.ID_IMPORTACION IS NOT NULL OR PD.F_IMPORTACION IS NOT NULL THEN 1
                    ELSE 0
                END) AS PROCESADOS,
                CASE
                    WHEN SUM(CASE
                        WHEN PD.ID_IMPORTACION IS NOT NULL OR PD.F_IMPORTACION IS NOT NULL THEN 1
                        ELSE 0
                    END) = 0 THEN 1
                    ELSE 0
                END AS PUEDE_ELIMINAR
            FROM PAGOSDIA PD
                LEFT JOIN CB ON CB.CDGEM = PD.CDGEM AND CB.CODIGO = PD.CDGCB
                LEFT JOIN IB ON IB.CDGEM = CB.CDGEM AND IB.CODIGO = CB.CDGIB
            WHERE (PD.ARCHIVO, PD.ID_LOTE_IMPORTACION) IN ({$lotesRecientes})
            GROUP BY PD.ARCHIVO, PD.ID_LOTE_IMPORTACION
            ORDER BY MAX(PD.FREGISTRO) DESC
        SQL;

        $sqlDesglose = <<<SQL
            SELECT
                ARCHIVO,
                ID_LOTE_IMPORTACION,
                TO_CHAR(TRUNC(PD.FECHA), 'YYYY-MM-DD') AS FECHA_ISO,
                TO_CHAR(TRUNC(PD.FECHA), 'DD/MM/YYYY') AS FECHA_FMT,
                COUNT(*) AS REGISTROS,
                SUM(PD.MONTO) AS MONTO,
                SUM(CASE WHEN NVL(PD.INCIDENCIA, 0) = 1 THEN 1 ELSE 0 END) AS INCIDENCIAS
            FROM PAGOSDIA PD
            WHERE (PD.ARCHIVO, PD.ID_LOTE_IMPORTACION) IN ({$lotesRecientes})
            GROUP BY ARCHIVO, ID_LOTE_IMPORTACION, TRUNC(PD.FECHA)
            ORDER BY TRUNC(PD.FECHA)
        SQL;

        try {
            $filas = $db->queryAll($sql);
            if (!is_array($filas) || $filas === []) {
                return [];
            }

            $desgloseRaw = $db->queryAll($sqlDesglose);
            $mapa = [];
            // Si el desglose falla, queryAll devuelve [] y el historial igual se muestra.
            if (is_array($desgloseRaw) && $desgloseRaw !== []) {
                foreach ($desgloseRaw as $d) {
                    $key = ((string) ($d['ARCHIVO'] ?? '')) . '|' . ((string) ($d['ID_LOTE_IMPORTACION'] ?? ''));
                    $mapa[$key][] = [
                        'FECHA' => $d['FECHA_ISO'] ?? ($d['FECHA'] ?? ''),
                        'FECHA_FMT' => $d['FECHA_FMT'] ?? '',
                        'REGISTROS' => (int) ($d['REGISTROS'] ?? 0),
                        'MONTO' => (float) ($d['MONTO'] ?? 0),
                        'INCIDENCIAS' => (int) ($d['INCIDENCIAS'] ?? 0),
                    ];
                }
            }

            foreach ($filas as &$fila) {
                $key = ((string) ($fila['ARCHIVO'] ?? '')) . '|' . ((string) ($fila['ID_LOTE_IMPORTACION'] ?? ''));
                $fila['DESGLOSE'] = $mapa[$key] ?? [];
                $numFechas = (int) ($fila['NUM_FECHAS'] ?? count($fila['DESGLOSE']));
                if ($numFechas > 1) {
                    if (empty($fila['DESGLOSE'])) {
                        $fila['FECHA_PAGO'] = 'Múltiples fechas';
                    }
                }
            }
            unset($fila);

            return $filas;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Todos los pagos de los archivos seleccionados, indicando si ya se consideraron en el cierre.
     *
     * @param list<array{archivo: string, id_lote: int|null}> $lotes
     * @return array<int, array<string, mixed>>
     */
    public function listarPagosExportacion(array $lotes): array
    {
        if ($lotes === []) {
            return [];
        }

        $db = new Database();
        if ($db->db_activa === null) {
            return [];
        }

        $condiciones = [];
        $params = [];
        foreach (array_values($lotes) as $i => $lote) {
            $cond = "PD.ARCHIVO = :archivo{$i}";
            $params["archivo{$i}"] = $lote['archivo'];
            if ($lote['id_lote'] !== null) {
                $cond .= " AND PD.ID_LOTE_IMPORTACION = :lote{$i}";
                $params["lote{$i}"] = $lote['id_lote'];
            }
            $condiciones[] = "({$cond})";
        }
        $filtro = implode(' OR ', $condiciones);

        $sql = <<<SQL
            SELECT
                PD.ARCHIVO,
                IB.NOMBRE AS CORRESPONSAL,
                TO_CHAR(PD.FECHA, 'DD/MM/YYYY') AS FECHA,
                PD.SECUENCIA,
                NVL(PD.REFERENCIA_ORIGINAL, PD.REFERENCIA) AS REFERENCIA_ORIGINAL,
                PD.REFERENCIA,
                PD.CDGNS,
                PD.CICLO,
                PD.NOMBRE,
                PD.MONTO,
                CASE WHEN NVL(PD.INCIDENCIA, 0) = 1 OR PD.CDGNS = '000000' THEN 'Sí' ELSE 'No' END AS INCIDENCIA,
                TRIM(PD.CDGPE_CORRIGE) AS CORREGIDO_POR,
                TO_CHAR(PD.F_CORRIGE_REF, 'DD/MM/YYYY HH24:MI') AS FECHA_CORRECCION,
                CASE WHEN PD.ID_IMPORTACION IS NOT NULL OR PD.F_IMPORTACION IS NOT NULL THEN 'Sí' ELSE 'No' END AS EN_CIERRE,
                PD.ID_IMPORTACION,
                TO_CHAR(PD.FREGISTRO, 'DD/MM/YYYY HH24:MI') AS FECHA_CARGA
            FROM PAGOSDIA PD
                LEFT JOIN CB ON CB.CDGEM = PD.CDGEM AND CB.CODIGO = PD.CDGCB
                LEFT JOIN IB ON IB.CDGEM = CB.CDGEM AND IB.CODIGO = CB.CDGIB
            WHERE PD.CDGEM = 'EMPFIN'
              AND PD.ESTATUS = 'A'
              AND ({$filtro})
            ORDER BY PD.ARCHIVO, PD.FECHA, PD.SECUENCIA
        SQL;

        try {
            $filas = $db->queryAll($sql, $params);
            return is_array($filas) ? $filas : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Indica si algún pago del lote ya fue procesado en cierre
     * (ID_IMPORTACION o F_IMPORTACION marcados).
     */
    public function loteProcesadoEnCierre(string $archivo, $idLote = null): bool
    {
        $archivo = trim($archivo);
        if ($archivo === '') {
            return true;
        }

        $db = new Database();
        if ($db->db_activa === null) {
            return true;
        }

        $params = ['archivo' => $archivo];
        $condLote = '';
        if ($idLote !== null && $idLote !== '') {
            $condLote = ' AND ID_LOTE_IMPORTACION = :id_lote';
            $params['id_lote'] = (int) $idLote;
        }

        $sql = <<<SQL
            SELECT COUNT(*) AS TOTAL
            FROM PAGOSDIA
            WHERE ARCHIVO = :archivo
              {$condLote}
              AND (ID_IMPORTACION IS NOT NULL OR F_IMPORTACION IS NOT NULL)
              AND ROWNUM = 1
        SQL;

        try {
            $row = $db->queryOne($sql, $params);
            return isset($row['TOTAL']) && (int) $row['TOTAL'] > 0;
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Elimina los pagos de un archivo/lote solo si ninguno fue procesado en cierre.
     *
     * @return array{ok: bool, eliminados: int, mensaje: string}
     */
    public function eliminarLoteImportacion(string $archivo, $idLote = null): array
    {
        $archivo = trim($archivo);
        if ($archivo === '') {
            return ['ok' => false, 'eliminados' => 0, 'mensaje' => 'Archivo requerido.'];
        }

        if ($this->loteProcesadoEnCierre($archivo, $idLote)) {
            return [
                'ok' => false,
                'eliminados' => 0,
                'mensaje' => 'No se puede eliminar: uno o más pagos ya fueron procesados en el cierre.',
            ];
        }

        $db = new Database();
        if ($db->db_activa === null) {
            return ['ok' => false, 'eliminados' => 0, 'mensaje' => 'No hay conexión a la base de datos.'];
        }

        $params = ['archivo' => $archivo];
        $condLote = '';
        if ($idLote !== null && $idLote !== '') {
            $condLote = ' AND ID_LOTE_IMPORTACION = :id_lote';
            $params['id_lote'] = (int) $idLote;
        }

        $sqlCount = <<<SQL
            SELECT COUNT(*) AS TOTAL
            FROM PAGOSDIA
            WHERE ARCHIVO = :archivo
              {$condLote}
              AND ID_IMPORTACION IS NULL
              AND F_IMPORTACION IS NULL
        SQL;

        $sqlDelete = <<<SQL
            DELETE FROM PAGOSDIA
            WHERE ARCHIVO = :archivo
              {$condLote}
              AND ID_IMPORTACION IS NULL
              AND F_IMPORTACION IS NULL
        SQL;

        try {
            $row = $db->queryOne($sqlCount, $params);
            $total = (int) ($row['TOTAL'] ?? 0);
            if ($total === 0) {
                return ['ok' => false, 'eliminados' => 0, 'mensaje' => 'No hay registros para eliminar.'];
            }

            if (!$db->insert($sqlDelete, $params)) {
                return ['ok' => false, 'eliminados' => 0, 'mensaje' => 'No se pudieron eliminar los registros.'];
            }

            return [
                'ok' => true,
                'eliminados' => $total,
                'mensaje' => "Se eliminaron {$total} pago(s) del archivo.",
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'eliminados' => 0, 'mensaje' => 'Error al eliminar el archivo.'];
        }
    }

    /**
     * @return array{INCIDENCIA: int, PROCESADO: int}|null
     */
    public function estadoPago(string $fecha, string $secuencia): ?array
    {
        $db = new Database();
        if ($db->db_activa === null) {
            return null;
        }

        $sql = <<<SQL
            SELECT
                CASE WHEN INCIDENCIA = 1 OR CDGNS = '000000' THEN 1 ELSE 0 END AS INCIDENCIA,
                CASE WHEN ID_IMPORTACION IS NOT NULL OR F_IMPORTACION IS NOT NULL THEN 1 ELSE 0 END AS PROCESADO
            FROM PAGOSDIA
            WHERE CDGEM = 'EMPFIN'
              AND TRUNC(FECHA) = TO_DATE(:fecha, 'YYYY-MM-DD')
              AND SECUENCIA = :secuencia
        SQL;

        try {
            $row = $db->queryOne($sql, ['fecha' => substr($fecha, 0, 10), 'secuencia' => $secuencia]);
            if (!is_array($row) || empty($row)) {
                return null;
            }
            return [
                'INCIDENCIA' => (int) ($row['INCIDENCIA'] ?? 0),
                'PROCESADO' => (int) ($row['PROCESADO'] ?? 0),
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function corregirIncidencia(
        string $fecha,
        string $secuencia,
        string $credito,
        string $ciclo,
        string $referencia,
        string $cdgocpe,
        string $tipo,
        string $usuarioCorrige = ''
    ): bool {
        $db = new Database();
        if ($db->db_activa === null) return false;

        $usuarioCorrige = trim($usuarioCorrige);
        if ($usuarioCorrige === '') $usuarioCorrige = ' ';

        // Conserva REFERENCIA_ORIGINAL del layout; si aún es null, usa la referencia actual.
        $sql = <<<SQL
            UPDATE PAGOSDIA
            SET CDGNS = :credito,
                CICLO = :ciclo,
                REFERENCIA_ORIGINAL = NVL(REFERENCIA_ORIGINAL, REFERENCIA),
                REFERENCIA = :referencia,
                TIPO = :tipo,
                CDGOCPE = :cdgocpe,
                NOMBRE = NVL((SELECT NOMBRE FROM NS WHERE CDGEM = 'EMPFIN' AND CODIGO = :credito_ns), 'SIN IDENTIFICAR'),
                EJECUTIVO = NVL((SELECT GET_NOMBRE_EMPLEADO(:cdgocpe_nom) FROM DUAL), ' '),
                INCIDENCIA = 0,
                CDGPE_CORRIGE = :usuario_corrige,
                F_CORRIGE_REF = SYSDATE,
                FACTUALIZA = SYSDATE
            WHERE TRUNC(FECHA) = TO_DATE(:fecha, 'YYYY-MM-DD')
              AND SECUENCIA = :secuencia
              AND (INCIDENCIA = 1 OR CDGNS = '000000')
              AND ID_IMPORTACION IS NULL
              AND F_IMPORTACION IS NULL
        SQL;

        return $db->insert($sql, [
            'credito' => $credito,
            'ciclo' => $ciclo,
            'referencia' => $referencia,
            'tipo' => $tipo,
            'cdgocpe' => $cdgocpe,
            'credito_ns' => $credito,
            'cdgocpe_nom' => $cdgocpe,
            'usuario_corrige' => $usuarioCorrige,
            'fecha' => substr($fecha, 0, 10),
            'secuencia' => $secuencia,
        ]);
    }

    /**
     * Nombre del grupo (NS) asociado al crédito, con ciclo entregado si existe.
     *
     * @return array{CDGNS: string, NOMBRE: string, CICLO: string|null}|null
     */
    public function obtenerGrupoPorCredito(string $credito): ?array
    {
        $credito = str_pad(preg_replace('/\D/', '', $credito), 6, '0', STR_PAD_LEFT);
        if ($credito === '' || $credito === '000000') {
            return null;
        }

        $db = new Database();
        if ($db->db_activa === null) {
            return null;
        }

        $sql = <<<SQL
            SELECT
                NS.CODIGO AS CDGNS,
                NVL(TRIM(NS.NOMBRE), '') AS NOMBRE,
                (
                    SELECT MIN(PRN.CICLO) KEEP (
                        DENSE_RANK FIRST ORDER BY
                            CASE WHEN REGEXP_LIKE(PRN.CICLO, '^[0-9]+$') THEN 0 ELSE 1 END,
                            LPAD(PRN.CICLO, 2, '0')
                    )
                    FROM PRN
                    WHERE PRN.CDGEM = NS.CDGEM
                      AND PRN.CDGNS = NS.CODIGO
                      AND PRN.SITUACION = 'E'
                ) AS CICLO
            FROM NS
            WHERE NS.CDGEM = 'EMPFIN'
              AND NS.CODIGO = :credito
        SQL;

        try {
            $row = $db->queryOne($sql, ['credito' => $credito]);
            if (!is_array($row) || empty($row['CDGNS'])) {
                return null;
            }
            $ciclo = isset($row['CICLO']) && $row['CICLO'] !== null && $row['CICLO'] !== ''
                ? self::normalizarCiclo((string) $row['CICLO'])
                : null;

            return [
                'CDGNS' => trim((string) $row['CDGNS']),
                'NOMBRE' => trim((string) ($row['NOMBRE'] ?? '')),
                'CICLO' => $ciclo,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Busca grupos por nombre (coincidencias parciales) con crédito, ciclo entregado y sucursal.
     *
     * @return array<int, array{CDGNS: string, NOMBRE: string, CICLO: string|null, SUCURSAL: string}>
     */
    public function buscarGruposPorNombre(string $nombre, int $limite = 25): array
    {
        $nombre = trim($nombre);
        if (mb_strlen($nombre) < 2) {
            return [];
        }

        $db = new Database();
        if ($db->db_activa === null) {
            return [];
        }

        $limite = max(1, min(50, $limite));

        $sql = <<<SQL
            SELECT * FROM (
                SELECT
                    NS.CODIGO AS CDGNS,
                    NVL(TRIM(NS.NOMBRE), '') AS NOMBRE,
                    NVL(TRIM(CO.NOMBRE), '') AS SUCURSAL,
                    (
                        SELECT MIN(PRN.CICLO) KEEP (
                            DENSE_RANK FIRST ORDER BY
                                CASE WHEN REGEXP_LIKE(PRN.CICLO, '^[0-9]+$') THEN 0 ELSE 1 END,
                                LPAD(PRN.CICLO, 2, '0')
                        )
                        FROM PRN
                        WHERE PRN.CDGEM = NS.CDGEM
                          AND PRN.CDGNS = NS.CODIGO
                          AND PRN.SITUACION = 'E'
                    ) AS CICLO
                FROM NS
                LEFT JOIN CO
                    ON CO.CODIGO = NS.CDGCO
                WHERE NS.CDGEM = 'EMPFIN'
                  AND UPPER(NS.NOMBRE) LIKE '%' || UPPER(:nombre) || '%'
                ORDER BY NS.NOMBRE, NS.CODIGO
            ) WHERE ROWNUM <= :limite
        SQL;

        try {
            $rows = $db->queryAll($sql, ['nombre' => $nombre, 'limite' => $limite]);
            if (!is_array($rows)) {
                return [];
            }
            $out = [];
            foreach ($rows as $row) {
                $ciclo = isset($row['CICLO']) && $row['CICLO'] !== null && $row['CICLO'] !== ''
                    ? self::normalizarCiclo((string) $row['CICLO'])
                    : null;
                $out[] = [
                    'CDGNS' => trim((string) ($row['CDGNS'] ?? '')),
                    'NOMBRE' => trim((string) ($row['NOMBRE'] ?? '')),
                    'CICLO' => $ciclo,
                    'SUCURSAL' => trim((string) ($row['SUCURSAL'] ?? '')),
                ];
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }
}
