<?php

namespace Core;

include_once dirname(__DIR__) . "/Core/App.php";

use PDO;

/**
 * @class Conn
 */

class Database
{
    private $configuracion;
    public $db_activa;

    function __construct($s = null, $u = null, $p = null)
    {
        $this->configuracion = App::getConfig();
        $this->Conecta($s, $u, $p);
    }

    private function Conecta($s = null, $u = null, $p = null)
    {
        if ($s !== null) $s = $this->configuracion[$s] ?? $s;
        $servidor = $s ?? $this->configuracion['SERVIDOR'];
        $esquema = $this->configuracion['ESQUEMA'] ?? 'ESIACOM';
        $puerto = trim((string) ($this->configuracion['PUERTO'] ?? ''));
        if ($puerto === '') {
            $puerto = '1521';
        }

        $cadena = "oci:dbname=//$servidor:$puerto/$esquema;charset=UTF8";
        $usuario = $u ?? $this->configuracion['USUARIO'];
        $password = $p ?? $this->configuracion['PASSWORD'];
        try {
            $this->db_activa =  new PDO($cadena, $usuario, $password);
        } catch (\PDOException $e) {
            self::baseNoDisponible("{$e->getMessage()}\nDatos de conexión: $cadena\nUsuario: $usuario\nPassword: $password");
            $this->db_activa =  null;
        }
    }

    private function baseNoDisponible($mensaje)
    {
        http_response_code(503);
        echo <<<HTML
            <!DOCTYPE html>
            <html lang="es">
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Sistema fuera de línea</title>
                <style>
                    body {
                        font-family: Arial, sans-serif;
                        text-align: center;
                        background-color: #f4f4f4;
                        color: #333;
                        margin: 0;
                        display: flex;
                        justify-content: center;
                        align-items: center;
                        height: 100vh;
                    }
                    .container {
                        background-color: #fff;
                        padding: 20px;
                        border-radius: 10px;
                        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
                    }
                    h1 {
                        font-size: 2em;
                        color: #d9534f;
                    }
                    p {
                        font-size: 1.2em;
                    }
                </style>
            </head>
            <body>
                <div class="container">
                    <h1>Sistema fuera de línea</h1>
                    <p>Estamos trabajando para resolver la situación. Por favor, vuelva a intentarlo más tarde.</p>
                </div>
                <input type="hidden" id="baseNoDisponible" value="$mensaje">
            </body>
            <script>
                window.onload = () => {
                    console.log(document.getElementById('baseNoDisponible').value)
                }
            </script>
            </html>
        HTML;
        exit();
    }

    public function AutoCommitOff()
    {
        $this->db_activa->setAttribute(PDO::ATTR_AUTOCOMMIT, 0);
    }

    public function AutoCommitOn()
    {
        $this->db_activa->setAttribute(PDO::ATTR_AUTOCOMMIT, 1);
    }

    public function IniciaTransaccion()
    {
        $this->db_activa->beginTransaction();
    }

    public function CancelaTransaccion()
    {
        $this->db_activa->rollBack();
    }

    public function ConfirmaTransaccion()
    {
        $this->db_activa->commit();
    }

    private function muestraError($e, $sql = null, $parametros = null)
    {
        $error = "Error en DB: " . $e->getMessage();

        if ($sql != null) $error .= "\nSql: " . $sql;
        if ($parametros != null) $error .= "\nDatos: " . print_r($parametros, 1);
        echo $error . "\n";
        return $error;
    }

    public function queryOne($sql, $params = [])
    {
        try {
            $stmt = $this->db_activa->prepare($sql);
            $stmt->execute($params);

            $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return array_shift($resultados);
        } catch (\PDOException $e) {
            self::muestraError($e, $sql, $params);
            return [];
        }
    }

    public function queryAll($sql, $params = [])
    {
        try {
            $stmt = $this->db_activa->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            self::muestraError($e, $sql, $params);
            return [];
        }
    }

    public function insert($sql, $params = [])
    {
        try {
            $stmt = $this->db_activa->prepare($sql);
            $stmt->execute($params);
            $err = $stmt->errorInfo();

            if ($err[0] != '00000')
                throw new \PDOException("Error en insert: " . print_r($err, 1) . "\nSql: $sql \nDatos: " . print_r($params, 1));

            return true;
        } catch (\PDOException $e) {
            self::muestraError($e, $sql, $params);
            return false;
        }
    }

    public function insertarBlob($sql, $datos, $blob = [], $clob = [])
    {
        if (!is_array($sql)) {
            $sql = [$sql];
            $datos = [$datos];
        }

        try {
            $this->db_activa->beginTransaction();

            foreach ($sql as $i => $value) {
                $stmt = $this->db_activa->prepare($sql[$i]);
                foreach ($datos[$i] as $key => $value) {
                    if (in_array($key, $blob)) $stmt->bindParam($key, $datos[$i][$key], PDO::PARAM_LOB);
                    else if (in_array($key, $clob)) $stmt->bindParam($key, $datos[$i][$key], PDO::PARAM_STR, strlen($datos[$i][$key]));
                    else $stmt->bindParam($key, $datos[$i][$key]);
                }

                if (!$stmt->execute()) throw new \Exception("Error en insertarBlob: " . print_r($this->db_activa->errorInfo(), 1) . "\nSql : $sql[$i] \nDatos : " . print_r($datos[$i], 1));
                if ($stmt->errorInfo()[0] != '00000') throw new \Exception("Error en insertarBlob: " . print_r($stmt->errorInfo(), 1) . "\nSql : $sql[$i] \nDatos : " . print_r($datos[$i], 1));
            }
            $this->db_activa->commit();
        } catch (\PDOException $e) {
            $this->db_activa->rollBack();
            throw new \Exception($e->getMessage());
        } catch (\Exception $e) {
            $this->db_activa->rollBack();
            throw new \Exception($e->getMessage());
        }
    }

    public function insertar($sql, $datos)
    {
        try {
            if (!$this->db_activa->prepare($sql)->execute($datos)) {
                throw new \Exception("Error en insertar: " . print_r($this->db_activa->errorInfo(), 1) . "\nSql : $sql \nDatos : " . print_r($datos, 1));
            }
        } catch (\PDOException $e) {
            throw new \Exception("Error en insertar: " . $e->getMessage() . "\nSql: $sql \nDatos: " . print_r($datos, 1));
        }
    }

    public function insertCheques($sql, $parametros)
    {
        $stmt = $this->db_activa->prepare($sql);
        $result = $stmt->execute($parametros);

        if ($result) return $result;

        $arr = $stmt->errorInfo();
        return "PDOStatement::errorInfo():\n" . json_encode($arr);
    }

    public function insertaMultiple($sql, $registros, $validacion = null)
    {
        try {
            $this->db_activa->beginTransaction();
            foreach ($registros as $i => $valores) {
                $stmt = $this->db_activa->prepare($sql[$i]);
                $result = $stmt->execute($valores);
                $err = $stmt->errorInfo();
                if (!$result || $err[0] != '00000')
                    throw new \PDOException("Error: " . print_r($err, 1) . "\nSql: " . $sql[$i] . "\nDatos: " . print_r($valores, 1));
            }

            if ($validacion != null) {
                $stmt = $this->db_activa->prepare($validacion['query']);
                $stmt->execute($validacion['datos']);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $resValidacion = $validacion['funcion']($result);
                if ($resValidacion['success'] == false) {
                    $this->db_activa->rollBack();
                    throw new \PDOException($resValidacion['mensaje']);
                }
            }

            return $this->db_activa->commit();
        } catch (\PDOException $e) {
            $this->db_activa->rollBack();
            self::muestraError($e);
            return false;
        }
    }

    public function eliminar($sql)
    {
        try {
            $stmt = $this->db_activa->prepare($sql);
            $stmt->execute();
            $err = $stmt->errorInfo();

            if ($err[0] != '00000')
                throw new \PDOException("Error en delete: " . print_r($err, 1) . "\nSql: $sql");

            return true;
        } catch (\PDOException $e) {
            self::muestraError($e, $sql);
            return false;
        }
    }

    public function EjecutaSP($sp, $parametros)
    {
        try {
            $sp = (strpos($sp, 'CALL ') === false ? 'CALL ' : '') . $sp;
            $stmt = $this->db_activa->prepare($sp);

            foreach ($parametros as $key => $value) {
                $stmt->bindValue(":$key", $value);
            }

            $output = '';
            $stmt->bindParam(':output', $output, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 4000);
            $stmt->execute();

            return $output;
        } catch (\PDOException $e) {
            throw new \Exception("Error en EjecutaSP: " . $e->getMessage() . "\nSP: $sp \nDatos: " . print_r($parametros, 1));
        }
    }

    public function queryProcedureReasignaciones(
        $credito,
        $ciclo,
        $nuevoAsesor,
        $nuevaSucursal,
        $usuario
    ) {
        $estatus = '';
        $resultado = '';
        $nuevoAsesor = trim((string) $nuevoAsesor);
        $nuevaSucursal = trim((string) $nuevaSucursal);

        $sql = 'BEGIN SP_REASIGNACIONES(
            :p_credito,
            :p_ciclo,
            :p_nuevo_asesor,
            :p_nueva_sucursal,
            :p_usuario,
            :p_estatus,
            :p_resultado
        ); END;';

        try {
            $stmt = $this->db_activa->prepare($sql);
            $stmt->bindValue(':p_credito', trim((string) $credito), PDO::PARAM_STR);
            $stmt->bindValue(':p_ciclo', trim((string) $ciclo), PDO::PARAM_STR);
            $stmt->bindValue(':p_nuevo_asesor', $nuevoAsesor !== '' ? $nuevoAsesor : null, $nuevoAsesor !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':p_nueva_sucursal', $nuevaSucursal !== '' ? $nuevaSucursal : null, $nuevaSucursal !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->bindValue(':p_usuario', trim((string) $usuario), PDO::PARAM_STR);
            $stmt->bindParam(':p_estatus', $estatus, PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT, 20);
            $stmt->bindParam(':p_resultado', $resultado, PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT, 4000);
            $stmt->execute();

            return [
                'ESTATUS' => trim((string) $estatus),
                'RESULTADO' => trim((string) $resultado),
            ];
        } catch (\Throwable $e) {
            return [
                'ESTATUS' => 'ERROR',
                'RESULTADO' => $e->getMessage(),
            ];
        }
    }

    /**
     * Importa y concilia un pago con SP_IMPORTA_CONCILIA (post cierre / liquidación GL).
     *
     * @return array{success: bool, resultado: string, validacion: int}
     */
    public function spImportaConcilia($credito, $ciclo, $monto, $fechaPago, $referencia, $ctaBancaria, $usuario, $identificador, $secuencia = 1)
    {
        $resImportacion = '';
        $valImportacion = '0';
        $fila = null;
        $filas = null;
        $idImportacion = null;

        $credito = (string) $credito;
        $ciclo = (string) $ciclo;
        $monto = (string) $monto;
        $fechaPago = (string) $fechaPago;
        $referencia = (string) $referencia;
        $ctaBancaria = (string) $ctaBancaria;
        $usuario = (string) $usuario;
        $identificador = (string) $identificador;
        $secuencia = (string) $secuencia;

        $sql = "BEGIN SP_IMPORTA_CONCILIA(
            p_CREDITO => :p_credito,
            p_CICLO => :p_ciclo,
            p_MONTO => :p_monto,
            p_FECHA_PAGO => TO_DATE(:p_fecha, 'YYYY-MM-DD'),
            p_REFERENCIA => :p_referencia,
            p_CTA_BANCARIA => :p_cta,
            p_USUARIO => :p_usuario,
            p_IDENTIFICADOR => :p_identificador,
            p_SECUENCIA => :p_secuencia,
            p_FILA => :p_fila,
            p_FILAS => :p_filas,
            p_ID_IMPORTACION => :p_id_importacion,
            p_RES_IMPORTACION => :p_res,
            p_VAL_IMPORTACION => :p_val
        ); END;";

        try {
            $stmt = $this->db_activa->prepare($sql);
            $stmt->bindParam(':p_credito', $credito, PDO::PARAM_STR, 20);
            $stmt->bindParam(':p_ciclo', $ciclo, PDO::PARAM_STR, 10);
            $stmt->bindParam(':p_monto', $monto, PDO::PARAM_STR, 30);
            $stmt->bindParam(':p_fecha', $fechaPago, PDO::PARAM_STR, 20);
            $stmt->bindParam(':p_referencia', $referencia, PDO::PARAM_STR, 120);
            $stmt->bindParam(':p_cta', $ctaBancaria, PDO::PARAM_STR, 20);
            $stmt->bindParam(':p_usuario', $usuario, PDO::PARAM_STR, 50);
            $stmt->bindParam(':p_identificador', $identificador, PDO::PARAM_STR, 30);
            $stmt->bindParam(':p_secuencia', $secuencia, PDO::PARAM_STR, 10);
            $stmt->bindValue(':p_fila', $fila, PDO::PARAM_NULL);
            $stmt->bindValue(':p_filas', $filas, PDO::PARAM_NULL);
            $stmt->bindValue(':p_id_importacion', $idImportacion, PDO::PARAM_NULL);
            $stmt->bindParam(':p_res', $resImportacion, PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT, 4000);
            $stmt->bindParam(':p_val', $valImportacion, PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT, 20);

            if (!$stmt->execute()) {
                $errorInfo = $stmt->errorInfo();
                return [
                    'success' => false,
                    'resultado' => $errorInfo[2] ?? ($errorInfo[1] ?? 'execute() retornó false sin detalle'),
                    'validacion' => -1,
                ];
            }
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'resultado' => $e->getMessage(),
                'validacion' => -1,
            ];
        }

        return [
            'success' => true,
            'resultado' => trim((string) $resImportacion),
            'validacion' => (int) $valImportacion,
        ];
    }
}
