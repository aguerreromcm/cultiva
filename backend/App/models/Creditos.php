<?php

namespace App\models;

defined("APPPATH") or die("Access denied");

use Core\Database;
use Core\Model;

class Creditos extends Model
{
    public static function GetRegionSucursal()
    {
        $qry = <<<SQL
            SELECT
                RG.CODIGO AS REGION,
                RG.NOMBRE AS NOMBRE_REGION,
                CO.CODIGO AS SUCURSAL,
                CO.NOMBRE AS NOMBRE_SUCURSAL
            FROM
                RG
                JOIN CO ON CO.CDGRG = RG.CODIGO
            WHERE
                RG.CDGEM = 'EMPFIN'
                AND CO.CDGEM = 'EMPFIN'
            ORDER BY
                RG.CODIGO,
                CO.CODIGO
        SQL;

        try {
            $db = new Database();
            $res = $db->queryAll($qry);
            return self::Responde(true, "Consulta exitosa", $res);
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al ejecutar la consulta', null, $e->getMessage());
        }
    }

    public static function GetReporteReferencias($datos)
    {
        $qry = <<<SQL
            SELECT
                NS.NOMBRE AS GRUPO,
                DT.CREDITO,
                DT.CICLO AS ULTIMO_CICLO,
                CASE PRN2.SITUACION
                    WHEN 'E' THEN 'ENTREGADO'
                    WHEN 'L' THEN 'LIQUIDADO'
                    ELSE 'N/A'
                END AS SITUACION,
                DT.SUCURSAL,
                DT.REGION,
                PPR.REF_PAYCASH AS REF_PAGO_PAYCASH,
                DT.PAGO_BANCOPPEL || FN_DV(DT.PAGO_BANCOPPEL) AS REF_PAGO_BANCOPPEL,
                DT.PAGO_OXXO || FN_DVREV(DT.PAGO_OXXO) AS REF_PAGO_OXXO,
                CPR.REF_PAYCASH AS REF_COMISION_PAYCASH,
                DT.COMISION_BANCOPPEL || FN_DV(DT.COMISION_BANCOPPEL) AS REF_COMISION_BANCOPPEL,
                DT.COMISION_OXXO || FN_DVREV(DT.COMISION_OXXO) AS REF_COMISION_OXXO
            FROM
                (SELECT
                    PRN.CDGNS AS CREDITO,
                    MAX(PRN.CICLO) AS CICLO,
                    PRN.CDGTPC,
                    CO.CODIGO || '-' || CO.NOMBRE AS SUCURSAL,
                    RG.CODIGO || '-' || RG.NOMBRE AS REGION,
                    'P' || PRN.CDGNS || PRN.CDGTPC AS PAGO_BANCOPPEL,
                    '1100000000001' || PRN.CDGNS || PRN.CDGTPC AS PAGO_OXXO,
                    '0' || PRN.CDGNS || PRN.CDGTPC AS COMISION_BANCOPPEL,
                    '1100000000000' || PRN.CDGNS || PRN.CDGTPC AS COMISION_OXXO
                FROM
                    PRN
                    JOIN CO ON CO.CODIGO = PRN.CDGCO
                    JOIN RG ON RG.CODIGO = CO.CDGRG 
                WHERE
                    PRN.CDGEM = 'EMPFIN'
                    FILTROS
                GROUP BY 
                    PRN.CDGNS,
                    PRN.CDGTPC,
                    CO.CODIGO,
                    CO.NOMBRE,
                    RG.CODIGO,
                    RG.NOMBRE
                ORDER BY
                    PRN.CDGNS) DT
            JOIN PAYCASH_REF PPR
                ON PPR.CDGEM = 'EMPFIN'
                AND PPR.CDGCLNS = DT.CREDITO
                AND PPR.CDGTPC = DT.CDGTPC
                AND PPR.TIPO = '1'
            JOIN PAYCASH_REF CPR
                ON CPR.CDGEM = 'EMPFIN'
                AND CPR.CDGCLNS = DT.CREDITO
                AND CPR.CDGTPC = DT.CDGTPC
                AND CPR.TIPO = '0'
            JOIN NS ON NS.CDGEM = 'EMPFIN' AND NS.CODIGO = DT.CREDITO
            JOIN PRN PRN2 ON PRN2.CDGNS = DT.CREDITO AND PRN2.CICLO = DT.CICLO
        SQL;

        $filtros = '';

        if (isset($datos['region']) && $datos['region'] !== '') {
            $filtros .= ' AND RG.CODIGO = :region';
            $prm['region'] = $datos['region'];
        }

        if (isset($datos['sucursal']) && $datos['sucursal'] !== '') {
            $filtros .= ' AND CO.CODIGO = :sucursal';
            $prm['sucursal'] = $datos['sucursal'];
        }


        if (!isset($datos['situacion'])) $filtros .= " AND PRN.SITUACION IN ('E', 'L')";
        else {
            if ($datos['situacion'] === '') $filtros .= " AND PRN.SITUACION IN ('E', 'L')";
            else {
                $filtros .= ' AND PRN.SITUACION = :situacion';
                $prm['situacion'] = $datos['situacion'];
            }
        }

        if (isset($datos['credito']) && $datos['credito'] !== '') {
            $filtros .= ' AND PRN.CDGNS = :credito';
            $prm['credito'] = $datos['credito'];
        }

        $qry = str_replace('FILTROS', $filtros, $qry);

        try {
            $db = new Database();
            $res = $db->queryAll($qry, $prm);
            return self::Responde(true, "Consulta exitosa", $res);
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al ejecutar la consulta', null, $e->getMessage());
        }
    }

    public static function SelectCreditoReasignacion($noCredito, $ciclo = null)
    {
        $noCredito = self::normalizarNumeroCredito($noCredito);
        if ($noCredito === '') return null;

        $query = <<<SQL
            SELECT 
                TRIM(SN.CDGNS) NO_CREDITO,
                NS.NOMBRE GRUPO,
                TRIM(SN.CICLO) CICLO,
                NVL(SN.CANTAUTOR, SN.CANTSOLIC) MONTO,
                SN.SITUACION,
                TRIM(SN.CDGCO) ID_SUCURSAL,
                GET_NOMBRE_SUCURSAL(SN.CDGCO) SUCURSAL,
                TRIM(SN.CDGOCPE) ID_ASESOR,
                GET_NOMBRE_EMPLEADO(SN.CDGOCPE) EJECUTIVO
            FROM 
                SN
                LEFT JOIN NS ON NS.CDGEM = SN.CDGEM AND NS.CODIGO = SN.CDGNS
            WHERE
                SN.CDGEM = 'EMPFIN'
                AND SN.CDGNS = :credito
                AND SN.CICLO FILTRO_CICLO
            ORDER BY
                SN.INICIO DESC
        SQL;

        $params = [
            'credito' => $noCredito
        ];

        try {
            $db = new Database();

            if ($ciclo !== null) {
                $query = str_replace('SN.CICLO FILTRO_CICLO', 'TRIM(SN.CICLO) = :ciclo', $query);
                $ciclo = trim((string) $ciclo);
                $params['ciclo'] = $ciclo;
                return $db->queryOne($query, $params);
            } else {
                $query = str_replace('FILTRO_CICLO', "NOT LIKE 'R%'", $query);
                return $db->queryAll($query, $params);
            }
        } catch (\Exception $e) {
            return null;
        }
    }

    private static function normalizarNumeroCredito($noCredito): string
    {
        $noCredito = trim((string) $noCredito);
        if ($noCredito === '') {
            return '';
        }

        if (ctype_digit($noCredito) && strlen($noCredito) < 6) {
            return str_pad($noCredito, 6, '0', STR_PAD_LEFT);
        }

        return $noCredito;
    }

    public static function ListaSucursalesReasignacion()
    {
        //////cambiar el parametro CDGPE
        $query = <<<sql
        SELECT DISTINCT 
            RG.CODIGO ID_REGION,
            RG.NOMBRE REGION,
            CO.CODIGO ID_SUCURSAL,
            CO.NOMBRE SUCURSAL
        FROM
            PCO, CO, RG
        WHERE
            PCO.CDGCO = CO.CODIGO
            AND CO.CDGRG = RG.CODIGO 
            AND PCO.CDGEM = 'EMPFIN'
        ORDER BY
	            SUCURSAL ASC
sql;

        $mysqli = new Database();
        return $mysqli->queryAll($query);
    }

    public static function ListaAsesoresReasignacion()
    {
        $query = <<<SQL
            SELECT
                TRIM(PE.CODIGO) ID_ASESOR,
                CONCATENA_NOMBRE(PE.NOMBRE1, PE.NOMBRE2, PE.PRIMAPE, PE.SEGAPE) ASESOR,
                TRIM(PE.CDGCO) ID_SUCURSAL
            FROM PE
            WHERE PE.CDGEM = 'EMPFIN'
              AND PE.ACTIVO = 'S'
              AND (PE.BLOQUEO = 'N' OR PE.BLOQUEO IS NULL)
            ORDER BY ASESOR ASC
        SQL;

        $db = new Database();
        return $db->queryAll($query);
    }

    public static function EjecutarReasignacion(
        $credito,
        $ciclo,
        $nuevoAsesor,
        $nuevaSucursal,
        $usuario
    ) {
        $db = new Database();
        return $db->queryProcedureReasignaciones(
            $credito,
            $ciclo,
            $nuevoAsesor,
            $nuevaSucursal,
            $usuario
        );
    }

    public static function GetReportePrestamos($datos)
    {
        $qry = <<<SQL
            SELECT
                Q1.*
                , CASE WHEN Q1.CAPITAL_PAGADO IS NOT NULL THEN Q1.CAPITAL_PAGADO + Q1.INT_PAGADO ELSE NULL END AS TOTAL_PAGADO
                , CASE WHEN Q1.INT_GEN IS NOT NULL THEN Q1.INT_GEN - Q1.INT_PAGADO ELSE NULL END AS SALDO_INT
            FROM (
                SELECT
                    SN.CDGNS CREDITO
                    , SN.CICLO
                    , NS.NOMBRE
                    , (SELECT COUNT(*) FROM CL, SC WHERE CL.CDGEM = SC.CDGEM AND CL.CODIGO = SC.CDGCL AND SC.CDGNS = SN.CDGNS AND SC.CDGEM = SN.CDGEM AND SC.CICLO = SN.CICLO AND SC.SITUACION = SN.SITUACION AND CL.SEXO IN ('F','E') AND SC.CDGEM = SN.CDGEM AND SC.CDGNS = SN.CDGNS AND SC.CICLO = SN.CICLO) MUJERES
                    , (SELECT COUNT(*) FROM CL, SC WHERE CL.CDGEM = SC.CDGEM AND CL.CODIGO = SC.CDGCL AND SC.CDGNS = SN.CDGNS AND SC.CDGEM = SN.CDGEM AND SC.CICLO = SN.CICLO AND SC.SITUACION = SN.SITUACION AND CL.SEXO IN ('M','H') AND SC.CDGEM = SN.CDGEM AND SC.CDGNS = SN.CDGNS AND SC.CICLO = SN.CICLO) HOMBRES
                    , RG.CODIGO || ' - ' || RG.NOMBRE AS REGION
                    , CO.CODIGO || ' - ' || CO.NOMBRE AS SUCURSAL
                    , TO_CHAR(SN.SOLICITUD, 'DD/MM/YYYY') SOLICITUD
                    , TO_CHAR(PRN.FAUTCAR, 'DD/MM/YYYY') AUTORIZACION
                    , CASE WHEN PRN.CANTENTRE IS NOT NULL THEN PRN.AUTCARPE || ' - ' || GET_NOMBRE_EMPLEADO(PRN.AUTCARPE) ELSE NULL END AUTORIZO
                    , SN.DURACION
                    , SN.TASA
                    , TO_CHAR(SN.INICIO, 'DD/MM/YYYY') INICIO
                    , TO_CHAR(FNFECHAPROXPAGO(SN.INICIO, SN.PERIODICIDAD, SN.DURACION), 'DD/MM/YYYY') FIN_CICLO
                    , CASE SN.SITUACION
                        WHEN 'A' THEN 'AUT. CARTE.'
                        WHEN 'S' THEN 'SOLICITADO'
                        WHEN 'R' THEN 'RECHAZADO'
                        ELSE ''
                    END SITUACION_SOLICITUD
                    , CASE PRN.SITUACION
                        WHEN 'A' THEN 'AUT. CARTE.'
                        WHEN 'D' THEN 'DEVUELTO'
                        WHEN 'E' THEN 'ENTREGADO'
                        WHEN 'L' THEN 'LIQUIDADO'
                        WHEN 'T' THEN 'AUT. TESOR.'
                        WHEN 'S' THEN 'SOLICITADO'
                        WHEN 'R' THEN 'RECHAZADO'
                        ELSE ''
                    END SITUACION_PRESTAMO
                    , ROUND(PARCIALIDADPRN(PRN.CDGEM, PRN.CDGNS, PRN.CICLO, NVL(PRN.CANTENTRE,PRN.CANTAUTOR), PRN.TASA, PRN.PLAZO, PRN.PERIODICIDAD, PRN.CDGMCI, PRN.INICIO, PRN.DIAJUNTA, PRN.MULTPER, PRN.PERIGRCAP, PRN.PERIGRINT, PRN.DESFASEPAGO, PRN.CDGTI, NULL),2) PARCIALIDAD
                    , SN.CANTSOLIC
                    , NULL DIAS_MORA
                    , PRN.CANTENTRE
                    , ROUND(CASE PRN.PERIODICIDAD
                        WHEN 'S' THEN NVL(PRN.CANTENTRE,0) + (NVL(PRN.TASA,0) * NVL(PRN.PLAZO,0) * NVL(PRN.CANTENTRE,0))/(4 * 100)
                        WHEN 'Q' THEN NVL(PRN.CANTENTRE,0) + (NVL(PRN.TASA,0) * NVL(PRN.PLAZO,0) * NVL(PRN.CANTENTRE,0) * 15)/(30 * 100)
                        WHEN 'C' THEN NVL(PRN.CANTENTRE,0) + (NVL(PRN.TASA,0) * NVL(PRN.PLAZO,0) * NVL(PRN.CANTENTRE,0))/(2 * 100)
                        WHEN 'M' THEN NVL(PRN.CANTENTRE,0) + (NVL(PRN.TASA,0) * NVL(PRN.PLAZO,0) * NVL(PRN.CANTENTRE,0))/(100)
                        ELSE 0
                    END - CANTENTRE, 2) INT_GEN
                    , NULL NO_PUEDO_PAGAR
                    , CASE WHEN PRN.CANTENTRE IS NOT NULL THEN PAGADOCAPITALPRN(PRN.CDGEM, PRN.CDGNS, PRN.CICLO, PRN.CDGMCI, TO_DATE(:fechaF, 'YYYY-MM-DD'), 'N') ELSE NULL END CAPITAL_PAGADO
                    , CASE WHEN PRN.CANTENTRE IS NOT NULL THEN PAGADOINTERESPRN(PRN.CDGEM, PRN.CDGNS, PRN.CICLO, TO_DATE(:fechaF, 'YYYY-MM-DD')) ELSE NULL END INT_PAGADO
                    , CASE WHEN PRN.CANTENTRE IS NOT NULL THEN SALDOCAPITALPRN(PRN.CDGEM, PRN.CDGNS, PRN.CICLO, PRN.CANTENTRE, PRN.TASA, PRN.PLAZO, PRN.PERIODICIDAD, PRN.CDGMCI, PRN.INICIO, PRN.DIAJUNTA, PRN.MULTPER, PRN.PERIGRCAP, PRN.PERIGRINT, PRN.DESFASEPAGO, PRN.CDGTI, PRN.MODOAPLIRECA, TO_DATE(:fechaF, 'YYYY-MM-DD'), NULL, 'N') ELSE NULL END SALDO_CAP
                    , CASE WHEN PRN.CANTENTRE IS NOT NULL THEN SALDOTOTALPRN(PRN.CDGEM, PRN.CDGNS, PRN.CICLO, PRN.CANTENTRE, PRN.TASA, PRN.PLAZO, PRN.PERIODICIDAD, PRN.CDGMCI, PRN.INICIO, PRN.DIAJUNTA, PRN.MULTPER, PRN.PERIGRCAP, PRN.PERIGRINT, PRN.DESFASEPAGO, PRN.CDGTI, PRN.MODOAPLIRECA, TO_DATE(:fechaF, 'YYYY-MM-DD')) ELSE NULL END SALDO_TOT
                    , CASE WHEN PRN.CANTENTRE IS NOT NULL THEN ROUND(SALDOVENCIDOCAPITALPRN(PRN.CDGEM, PRN.CDGNS, PRN.CICLO, PRN.CANTENTRE, PRN.TASA, PRN.PLAZO, PRN.PERIODICIDAD, PRN.CDGMCI, PRN.INICIO, PRN.DIAJUNTA, PRN.MULTPER, PRN.PERIGRCAP, PRN.PERIGRINT, PRN.DESFASEPAGO, PRN.CDGTI, PRN.MODOAPLIRECA, TO_DATE(:fechaF, 'YYYY-MM-DD'), NULL, 'S'), 2) ELSE NULL END MORA_TOT
                    , CASE WHEN PRN.CANTENTRE IS NOT NULL AND SN.CICLO = (SELECT MAX(A.CICLO) CICLO FROM PRN A WHERE A.CDGEM = PRN.CDGEM AND A.SITUACION <> 'D' AND A.CDGNS = PRN.CDGNS) THEN FNSDOGARANTIA(PRN.CDGEM, PRN.CDGNS, PRN.CICLO, 'G', TO_DATE(:fechaF, 'YYYY-MM-DD')) ELSE NULL END SALDO_GL
                    , SN.CDGOCPE || ' - ' || GET_NOMBRE_EMPLEADO(SN.CDGOCPE) ASESOR
                    , CO.CDGPE || ' - ' || GET_NOMBRE_EMPLEADO(CO.CDGPE) NOM_GERENTE
                    , TPC.NOMBRE TIPO_CARTERA
                FROM
                    SN
                    LEFT JOIN PRN ON PRN.CDGNS = SN.CDGNS AND PRN.CICLO = SN.CICLO AND PRN.SOLICITUD = SN.SOLICITUD
                    LEFT JOIN TPC ON TPC.CDGEM = PRN.CDGEM AND TPC.CODIGO = PRN.CDGTPC
                    LEFT JOIN NS ON NS.CODIGO = SN.CDGNS
                    LEFT JOIN CO ON CO.CODIGO = SN.CDGCO
                    LEFT JOIN RG ON RG.CODIGO = CO.CDGRG
                WHERE
                    SN.SOLICITUD BETWEEN TO_DATE(:fechaI, 'YYYY-MM-DD') AND TO_DATE(:fechaF, 'YYYY-MM-DD')
                    FILTROS
            ) Q1
            ORDER BY
                Q1.SOLICITUD DESC
        SQL;

        $filtros = '';
        $prm = [
            'fechaI' => $datos['fechaI'],
            'fechaF' => $datos['fechaF']
        ];

        if (isset($datos['region']) && $datos['region'] !== '') {
            $filtros .= ' AND RG.CODIGO = :region';
            $prm['region'] = $datos['region'];
        }

        if (isset($datos['sucursal']) && $datos['sucursal'] !== '') {
            $filtros .= ' AND CO.CODIGO = :sucursal';
            $prm['sucursal'] = $datos['sucursal'];
        }

        if (isset($datos['sitSolicitud']) && $datos['sitSolicitud'] !== '') {
            $filtros .= ' AND SN.SITUACION = :sitSolicitud';
            $prm['sitSolicitud'] = $datos['sitSolicitud'];
        }

        if (isset($datos['sitPrestamo']) && $datos['sitPrestamo'] !== '') {
            $filtros .= ' AND PRN.SITUACION = :sitPrestamo';
            $prm['sitPrestamo'] = $datos['sitPrestamo'];
        }

        $qry = str_replace('FILTROS', $filtros, $qry);

        try {
            $db = new Database();
            $res = $db->queryAll($qry, $prm);
            return self::Responde(true, "Consulta exitosa", $res);
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al ejecutar la consulta', null, $e->getMessage());
        }
    }

    public static function GetParametrosCorreos()
    {
        $qry1 = <<<SQL
            SELECT
                'AREA' AS TIPO,
                AREA AS VALOR,
                AREA AS MOSTRAR
            FROM (
                SELECT COLUMN_VALUE AS AREA
                FROM TABLE(SYS.ODCIVARCHAR2LIST(
                    'Administradora Sucursal', 'Call Center', 'Cartera', 'Cumplimiento', 'Dirección General',
                    'Gerente Sucursal', 'Operaciones Ofic. Central', 'Sistemas', 'Soporte Operativo'
                ))
                UNION
                SELECT AREA FROM CORREO_DIRECTORIO WHERE ESTATUS = 'A'
            )
            ORDER BY
                AREA
        SQL;

        $qry2 = <<<SQL
            SELECT
                'SUCURSAL' AS TIPO,
                CODIGO AS VALOR,
                CODIGO || ' - ' || NOMBRE AS MOSTRAR
            FROM
                CO
            ORDER BY
                NOMBRE
        SQL;

        $qry3 = <<<SQL
            SELECT
                'GRUPO' AS TIPO
                , TO_CHAR(CG.ID) AS VALOR
                , CG.GRUPO AS MOSTRAR
                , NVL(USUARIOS, 0) AS USUARIOS
            FROM
                CORREO_GRUPO CG
                LEFT JOIN (
                    SELECT
                        ID_GRUPO
                        , COUNT(ID_CORREO) AS USUARIOS
                    FROM
                        CORREO_DIRECTORIO_GRUPO
                    GROUP BY
                        ID_GRUPO
                ) CDG ON CDG.ID_GRUPO = CG.ID
            WHERE
                CG.ESTATUS = 'A'
            ORDER BY
                CG.GRUPO
        SQL;

        $qry4 = <<<SQL
            SELECT
                'SUCURSALES' AS TIPO,
                CODIGO AS VALOR,
                CODIGO || ' - ' || NOMBRE AS MOSTRAR
            FROM
                CO
            ORDER BY
                NOMBRE
        SQL;

        try {
            $db = new Database();
            $res1 = $db->queryAll($qry1);
            $res2 = $db->queryAll($qry2);
            $res3 = $db->queryAll($qry3);
            $res4 = $db->queryAll($qry4);

            $res = array_merge($res1, $res2, $res3, $res4);
            return self::Responde(true, 'Parámetros de correos encontrados', $res);
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al buscar parámetros de correos', null, $e->getMessage());
        }
    }

    public static function GetCorreos($datos)
    {
        $qry = <<<SQL
            SELECT
                ID,
                NOMBRE,
                CORREO,
                AREA,
                SUCURSAL
            FROM
                CORREO_DIRECTORIO
        SQL;

        $filtros = [];
        $prm = [];

        if (isset($datos['area'])) {
            $filtros[] = 'AREA = :area';
            $prm['area'] = $datos['area'];
        }

        if (isset($datos['sucursal'])) {
            $filtros[] = 'SUCURSAL = :sucursal';
            $prm['sucursal'] = $datos['sucursal'];
        }

        if (count($filtros) > 0) $qry .= ' WHERE ' . implode(' AND ', $filtros);

        try {
            $db = new Database();
            $res = $db->queryAll($qry, $prm);
            return self::Responde(true, 'Correos encontrados', $res);
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al buscar correos', null, $e->getMessage());
        }
    }

    public static function GetCorreosGrupo($datos)
    {
        $qry = <<<SQL
            SELECT
                CDG.ID_CORREO,
                CD.CORREO,
                CDG.EDITABLE
            FROM
                CORREO_DIRECTORIO_GRUPO CDG
                LEFT JOIN CORREO_DIRECTORIO CD ON CD.ID = CDG.ID_CORREO
                LEFT JOIN CORREO_GRUPO CG ON CG.ID = CDG.ID_GRUPO
            WHERE
                CDG.ID_GRUPO = :grupo 
        SQL;

        $prm = [
            'grupo' => $datos['grupo']
        ];

        try {
            $db = new Database();
            $res = $db->queryAll($qry, $prm);
            return self::Responde(true, 'Correos de grupo encontrados', $res);
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al buscar correos de grupo', null, $e->getMessage());
        }
    }

    public static function AgregaCorreoGrupo($datos)
    {
        $qry = <<<SQL
            INSERT INTO CORREO_DIRECTORIO_GRUPO (ID_GRUPO, ID_CORREO, EDITABLE, USUARIO_CREACION, USUARIO_MODIFICACION)
            VALUES (:grupo, :correo, 1, :usuario, :usuario)
        SQL;

        $qrys = [];
        $prm = [];
        foreach ($datos['correos'] ?? [] as $value) {
            $qrys[] = $qry;
            $prm[] = [
                'grupo' => $datos['grupo'],
                'correo' => $value,
                'usuario' => $datos['usuario']
            ];
        }

        if (count($qrys) === 0) return self::Responde(false, 'No se recibieron correos para agregar al grupo');

        try {
            $db = new Database();
            $db->insertarBlob($qrys, $prm);
            return self::Responde(true, 'Correo agregado a grupo correctamente');
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al agregar correo a grupo', null, $e->getMessage());
        }
    }

    public static function EliminaCorreoGrupo($datos)
    {
        $qry = <<<SQL
            DELETE FROM CORREO_DIRECTORIO_GRUPO
            WHERE ID_GRUPO = :grupo
            AND ID_CORREO = :correo
            AND EDITABLE = 1
        SQL;

        $qrys = [];
        $parametros = [];

        foreach ($datos['correos'] ?? [] as $value) {
            $qrys[] = $qry;
            $parametros[] = [
                'grupo' => $datos['grupo'],
                'correo' => $value
            ];
        }

        if (count($qrys) === 0) return self::Responde(false, 'No se recibieron correos para quitar del grupo');

        try {
            $db = new Database();
            $db->insertarBlob($qrys, $parametros);
            return self::Responde(true, 'Correo eliminado del grupo correctamente');
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al eliminar correo de grupo', null, $e->getMessage());
        }
    }

    public static function AgregaCorreo($datos)
    {
        $qry = <<<SQL
            INSERT INTO CORREO_DIRECTORIO (CORREO, NOMBRE, AREA, SUCURSAL, ESTATUS, USUARIO_CREACION, USUARIO_MODIFICACION)
            VALUES (:correo, :nombre, :area, :sucursal, 'A', :usuario, :usuario)
        SQL;

        $parametros = [
            'correo' => $datos['correo'],
            'nombre' => $datos['nombre'],
            'area' => $datos['area'],
            'sucursal' => $datos['sucursal'],
            'usuario' => $datos['usuario']
        ];

        try {
            $db = new Database();
            $db->insertar($qry, $parametros);
            return self::Responde(true, 'Correo registrado correctamente');
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al registrar correo', null, $e->getMessage());
        }
    }

    public static function AgregaGrupo($datos)
    {
        $qry = <<<SQL
            INSERT INTO CORREO_GRUPO (GRUPO, ESTATUS, USUARIO_CREACION, USUARIO_MODIFICACION)
            VALUES (:grupo, 'A', :usuario, :usuario)
        SQL;

        $prm = [
            'grupo' => $datos['grupo'],
            'usuario' => $datos['usuario']
        ];

        try {
            $db = new Database();
            $db->insertar($qry, $prm);
            return self::Responde(true, 'Grupo registrado correctamente');
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al registrar grupo', null, $e->getMessage());
        }
    }

    public static function EliminaGrupo($datos)
    {
        $qry = <<<SQL
            DELETE FROM CORREO_GRUPO CG
            WHERE CG.ID = :grupo
            AND NOT EXISTS (SELECT 1 FROM CORREO_DIRECTORIO_GRUPO CDG WHERE CDG.ID_GRUPO = CG.ID)
        SQL;

        $prm = [
            'grupo' => $datos['grupo']
        ];

        try {
            $db = new Database();
            $miembros = $db->queryAll('SELECT ID_CORREO FROM CORREO_DIRECTORIO_GRUPO WHERE ID_GRUPO = :grupo', $prm);
            if (count($miembros) > 0) return self::Responde(false, 'El grupo tiene correos asignados y no se puede eliminar');

            $aplicaciones = $db->queryAll('SELECT ID_APLICACION FROM CORREO_APLICACION_GRUPO WHERE ID_GRUPO = :grupo', $prm);
            if (count($aplicaciones) > 0) return self::Responde(false, 'El grupo está asignado a un proceso y no se puede eliminar');

            $db->insertar($qry, $prm);
            return self::Responde(true, 'Grupo eliminado correctamente');
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al eliminar grupo', null, $e->getMessage());
        }
    }
    /**
     * Consulta crédito ciclo 01 / situación Entregado para pago manual con GL.
     */
    public static function ConsultaPagoGL($credito)
    {
        $credito = self::normalizarNumeroCredito($credito);
        if ($credito === '' || !ctype_digit($credito) || strlen($credito) !== 6) {
            return self::Responde(false, 'Ingrese un número de crédito válido de 6 dígitos.');
        }

        $qry = <<<SQL
            SELECT
                PRN.CDGNS,
                PRN.CICLO,
                PRN.SITUACION,
                fnSdoGarantia('EMPFIN', PRN.CDGNS, PRN.CICLO, 'G') AS GARANTIA,
                fnRegresaSdoGrupo('EMPFIN', PRN.CDGNS, PRN.CICLO) AS SALDO,
                TO_CHAR(
                    TRUNC(PRN.INICIO + (DECODE(PRN.PERIODICIDAD, 'S', 7, 'C', 14, 'Q', 15, 'M', 30, 7) * PRN.PLAZO)),
                    'YYYY-MM-DD'
                ) AS FECHA_FIN,
                TO_CHAR(
                    TRUNC(PRN.INICIO + (DECODE(PRN.PERIODICIDAD, 'S', 7, 'C', 14, 'Q', 15, 'M', 30, 7) * PRN.PLAZO)),
                    'DD/MM/YYYY'
                ) AS FECHA_FIN_FMT,
                'P' || PRN.CDGNS || PRN.CDGTPC || FN_DV('P' || PRN.CDGNS || PRN.CDGTPC) AS REFERENCIA
            FROM PRN
            WHERE PRN.CDGEM = 'EMPFIN'
                AND PRN.CICLO = '01'
                AND PRN.SITUACION = 'E'
                AND PRN.CDGNS = :credito
        SQL;

        try {
            $db = new Database();
            $row = $db->queryOne($qry, ['credito' => $credito]);
            if (!$row) {
                return self::Responde(
                    false,
                    'El crédito no existe, no está en ciclo 01 o no se encuentra en situación Entregado.'
                );
            }

            $garantia = (float) ($row['GARANTIA'] ?? 0);
            $saldo = (float) ($row['SALDO'] ?? 0);
            $fechaFin = (string) ($row['FECHA_FIN'] ?? '');
            $fechaConsulta = date('Y-m-d');
            $rango = self::calcularRangoFechaAplicacionGL($fechaFin, $fechaConsulta);

            $datos = [
                'CDGNS' => trim((string) $row['CDGNS']),
                'CICLO' => trim((string) $row['CICLO']),
                'SITUACION' => trim((string) $row['SITUACION']),
                'GARANTIA' => $garantia,
                'SALDO' => $saldo,
                'FECHA_FIN' => $fechaFin,
                'FECHA_FIN_FMT' => (string) ($row['FECHA_FIN_FMT'] ?? ''),
                'REFERENCIA' => trim((string) ($row['REFERENCIA'] ?? '')),
                'FECHA_CONSULTA' => $fechaConsulta,
                'INICIO_ULTIMA_SEMANA' => $rango['inicio_ultima_semana'],
                'FECHA_MINIMA' => $rango['minima'],
                'FECHA_MAXIMA' => $rango['maxima'],
                'RANGO_DISPONIBLE' => $rango['disponible'],
                'LIQUIDA' => ($saldo > 0 && $garantia >= $saldo),
            ];

            if (!$rango['disponible']) {
                return self::Responde(
                    true,
                    'Crédito encontrado, pero la fecha actual no permite registrar el pago con GL (fuera de los últimos 6 días del crédito o del rango de días hábiles).',
                    $datos
                );
            }

            return self::Responde(true, 'Crédito encontrado', $datos);
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al consultar el crédito para pago con GL', null, $e->getMessage());
        }
    }

    /**
     * Aplica el pago con garantía líquida mediante SP_IMPORTA_CONCILIA.
     */
    public static function AplicarPagoGL(array $datos)
    {
        $credito = self::normalizarNumeroCredito($datos['credito'] ?? '');
        $fechaPago = trim((string) ($datos['fecha_pago'] ?? ''));
        $usuario = trim((string) ($datos['usuario'] ?? ''));

        if ($credito === '' || !ctype_digit($credito) || strlen($credito) !== 6) {
            return self::Responde(false, 'Ingrese un número de crédito válido de 6 dígitos.');
        }
        if ($fechaPago === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaPago)) {
            return self::Responde(false, 'Seleccione una fecha de aplicación válida.');
        }
        if ($usuario === '') {
            return self::Responde(false, 'Usuario no válido.');
        }

        $consulta = self::ConsultaPagoGL($credito);
        if (!($consulta['success'] ?? false)) {
            return $consulta;
        }

        $info = $consulta['datos'] ?? [];
        if (!($info['RANGO_DISPONIBLE'] ?? false)) {
            return self::Responde(false, 'No hay fechas disponibles para registrar el pago con GL en este momento.');
        }

        $minima = (string) ($info['FECHA_MINIMA'] ?? '');
        $maxima = (string) ($info['FECHA_MAXIMA'] ?? '');
        if ($fechaPago < $minima || $fechaPago > $maxima) {
            return self::Responde(
                false,
                'La fecha de aplicación debe estar entre ' . self::formatoFechaMx($minima) . ' y ' . self::formatoFechaMx($maxima) . '.'
            );
        }

        $garantia = (float) ($info['GARANTIA'] ?? 0);
        if ($garantia <= 0) {
            return self::Responde(false, 'El crédito no tiene saldo de garantía líquida para aplicar.');
        }

        $referencia = (string) ($info['REFERENCIA'] ?? '');
        $ciclo = (string) ($info['CICLO'] ?? '01');
        $identificador = date('dmYHis');

        try {
            $db = new Database();
            ob_start();
            $res = $db->spImportaConcilia(
                $credito,
                $ciclo,
                $garantia,
                $fechaPago,
                $referencia,
                '12',
                $usuario,
                $identificador,
                1
            );
            ob_end_clean();

            if (!($res['success'] ?? false) || (int) ($res['validacion'] ?? 0) !== 1) {
                $mensaje = trim((string) ($res['resultado'] ?? ''));
                if ($mensaje === '') {
                    $mensaje = 'No fue posible aplicar el pago con GL.';
                }
                return self::Responde(false, $mensaje, null, $res);
            }

            $actualizado = self::ConsultaPagoGL($credito);
            $mensajeOk = 'Pago con GL registrado correctamente.';
            if (!empty($info['LIQUIDA'])) {
                $mensajeOk = 'Pago con GL registrado correctamente. El crédito fue liquidado.';
            }

            return self::Responde(true, $mensajeOk, [
                'aplicado' => true,
                'liquida' => (bool) ($info['LIQUIDA'] ?? false),
                'credito' => $credito,
                'ciclo' => $ciclo,
                'monto' => $garantia,
                'fecha_pago' => $fechaPago,
                'referencia' => $referencia,
                'consulta' => ($actualizado['success'] ?? false) ? ($actualizado['datos'] ?? null) : null,
                'consulta_mensaje' => $actualizado['mensaje'] ?? null,
            ]);
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al aplicar el pago con GL', null, $e->getMessage());
        }
    }

    /**
     * Rango permitible: intersección de [fecha_fin-6, fecha_fin] con [día hábil anterior, día hábil posterior].
     * Si no existe catálogo de festivos, solo se excluyen sábados y domingos.
     */
    private static function calcularRangoFechaAplicacionGL(string $fechaFin, string $fechaConsulta): array
    {
        $inicioUltimaSemana = date('Y-m-d', strtotime($fechaFin . ' -6 days'));
        $festivos = self::obtenerFestivosGL($fechaConsulta);
        $prev = self::diaHabilAnteriorGL($fechaConsulta, $festivos);
        $next = self::diaHabilSiguienteGL($fechaConsulta, $festivos);

        $minima = max($inicioUltimaSemana, $prev);
        $maxima = min($fechaFin, $next);
        $disponible = ($minima <= $maxima);

        return [
            'disponible' => $disponible,
            'inicio_ultima_semana' => $inicioUltimaSemana,
            'minima' => $disponible ? $minima : null,
            'maxima' => $disponible ? $maxima : null,
        ];
    }

    private static function obtenerFestivosGL(string $fechaConsulta): array
    {
        $qry = <<<SQL
            SELECT TO_CHAR(FECHA, 'YYYY-MM-DD') AS FECHA
            FROM DIAS_FESTIVOS
            WHERE FECHA BETWEEN TO_DATE(:inicio, 'YYYY-MM-DD') AND TO_DATE(:fin, 'YYYY-MM-DD')
            ORDER BY FECHA ASC
        SQL;

        // Cultiva puede no tener DIAS_FESTIVOS; Database::queryAll imprime el error y rompe el JSON.
        ob_start();
        try {
            $db = new Database();
            $inicio = date('Y-m-d', strtotime($fechaConsulta . ' -15 days'));
            $fin = date('Y-m-d', strtotime($fechaConsulta . ' +15 days'));
            $rows = $db->queryAll($qry, ['inicio' => $inicio, 'fin' => $fin]);
        } catch (\Throwable $e) {
            $rows = [];
        }
        ob_end_clean();

        if (!is_array($rows) || empty($rows)) {
            return [];
        }

        $festivos = [];
        foreach ($rows as $row) {
            if (!empty($row['FECHA'])) {
                $festivos[] = $row['FECHA'];
            }
        }
        return $festivos;
    }

    private static function diaHabilAnteriorGL(string $fecha, array $festivos): string
    {
        $dia = date('Y-m-d', strtotime($fecha . ' -1 day'));
        if (in_array($dia, $festivos, true) || (int) date('N', strtotime($dia)) >= 6) {
            return self::diaHabilAnteriorGL($dia, $festivos);
        }
        return $dia;
    }

    private static function diaHabilSiguienteGL(string $fecha, array $festivos): string
    {
        $dia = date('Y-m-d', strtotime($fecha . ' +1 day'));
        if (in_array($dia, $festivos, true) || (int) date('N', strtotime($dia)) >= 6) {
            return self::diaHabilSiguienteGL($dia, $festivos);
        }
        return $dia;
    }

    private static function formatoFechaMx(string $ymd): string
    {
        $ts = strtotime($ymd);
        return $ts ? date('d/m/Y', $ts) : $ymd;
    }
}
