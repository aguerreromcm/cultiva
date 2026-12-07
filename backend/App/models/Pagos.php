<?php

namespace App\models;

defined("APPPATH") or die("Access denied");

use Core\Database;
use Core\Model;

class Pagos extends Model
{
    /**
     * Pagos por corresponsal con grupo, sucursal y región.
     * Solo incluye créditos/ciclos con al menos 20 pagos en el rango.
     */
    public static function GetReportePagosCorresponsal(array $datos)
    {
        $qry = <<<SQL
            SELECT
                Q1.CREDITO,
                Q1.CICLO,
                NS.NOMBRE AS GRUPO,
                RG.CODIGO AS CDG_REGION,
                RG.NOMBRE AS REGION,
                CO.CODIGO AS CDG_SUCURSAL,
                CO.NOMBRE AS SUCURSAL,
                Q1.CORRESPONSAL,
                Q1.PAGOS,
                Q1.TOTAL_CICLO
            FROM (
                SELECT
                    MP.CDGNS AS CREDITO,
                    MP.CICLO,
                    CASE MP.CDGCB
                        WHEN '31' THEN 'BANCOPEL'
                        WHEN '20' THEN 'OXXO'
                        WHEN '64' THEN 'PAYCASH'
                        ELSE 'DESCONOCIDO'
                    END AS CORRESPONSAL,
                    COUNT(*) AS PAGOS,
                    SUM(COUNT(*)) OVER (PARTITION BY MP.CDGNS, MP.CICLO) AS TOTAL_CICLO
                FROM MP
                WHERE MP.TIPO = 'PD'
                    AND MP.CDGCB <> '12'
                    AND MP.FDEPOSITO BETWEEN TO_DATE(:fini, 'YYYY-MM-DD') AND TO_DATE(:ffin, 'YYYY-MM-DD')
                GROUP BY
                    MP.CDGNS,
                    MP.CICLO,
                    MP.CDGCB
            ) Q1
                LEFT JOIN NS ON NS.CODIGO = Q1.CREDITO AND NS.CDGEM = 'EMPFIN'
                LEFT JOIN CO ON CO.CODIGO = NS.CDGCO AND CO.CDGEM = NS.CDGEM
                LEFT JOIN RG ON RG.CODIGO = CO.CDGRG AND RG.CDGEM = CO.CDGEM
            WHERE Q1.TOTAL_CICLO >= 20
            ORDER BY
                Q1.CREDITO,
                Q1.CICLO,
                Q1.CORRESPONSAL
        SQL;

        $prm = [
            'fini' => $datos['fechaInicial'],
            'ffin' => $datos['fechaFinal'],
        ];

        try {
            $db = new Database();
            $res = $db->queryAll($qry, $prm);
            return self::Responde(true, 'Consulta exitosa', $res);
        } catch (\Exception $e) {
            return self::Responde(false, 'Error al ejecutar la consulta', null, $e->getMessage());
        }
    }
}
