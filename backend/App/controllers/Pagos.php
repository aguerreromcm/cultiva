<?php

namespace App\controllers;

defined("APPPATH") or die("Access denied");

use App\models\Creditos as CreditosDao;
use App\models\Pagos as PagosDao;
use App\services\AplicacionPagosService;
use App\services\CierreDiaService;
use App\services\ImportacionPagosService;
use App\services\PagosNoIdentificadosService;
use Core\Controller;
use Core\View;

class Pagos extends Controller
{
    private $_contenedor;

    public function __construct()
    {
        parent::__construct();
        $this->_contenedor = new Contenedor;
        View::set('header', $this->_contenedor->header());
        View::set('footer', $this->_contenedor->footer());
    }

    /**
     * Vista principal: importación de layouts de corresponsales y proceso de cierre de día.
     */
    public function CierreDia()
    {
        $estadoCierre = json_encode(CierreDiaService::estado()['datos']);
        $msgEnEjecucion = json_encode(CierreDiaService::MSG_EN_EJECUCION);

        $extraFooter = <<<HTML
        <script>
            {$this->mensajes}
            {$this->consultaServidor}
            {$this->configuraTabla}
            {$this->actualizaDatosTabla}
            {$this->descargaExcel}

            const idTablaPreview = "tabla-preview-importacion";
            const idTablaHistorial = "tabla-historial-importacion";
            const idTablaIncidencias = "tabla-incidencias-importacion";
            const idTablaDetalle = "tabla-detalle-importacion";

            let previewActual = null;
            let historialActual = [];
            const seleccionExport = new Set();
            let estadoCierre = {$estadoCierre};
            let cierreEnProceso = !!estadoCierre.ejecutando;
            let fechaCierreProceso = estadoCierre.fecha || null;
            let timerCierre = null;
            let timerTranscurrido = null;
            const msgCierreEnProceso = {$msgEnEjecucion};

            const bloqueadoPorCierre = () => {
                if (!cierreEnProceso) return false;
                showWarning(msgCierreEnProceso);
                return true;
            };
            window.bloqueadoPorCierre = bloqueadoPorCierre;

            const formateaMoneda = (v) => {
                const n = parseFloat(v);
                if (isNaN(n)) return "-";
                return n.toLocaleString("es-MX", { style: "currency", currency: "MXN" });
            };

            const renderPreview = (filas) => {
                const datos = (filas || []).map((f) => {
                    const motivoDup = (f.MOTIVO_DUPLICADO || f.MOTIVO_INCIDENCIA || "").trim();
                    const motivo = (f.MOTIVO_INCIDENCIA || "").trim();
                    let estatus;
                    if (f.DUPLICADO) {
                        estatus = "<span class='badge-duplicado'>" + (motivoDup || "Duplicado") + "</span>";
                    } else if (f.INCIDENCIA) {
                        estatus = "<span class='badge-revisar'>" + (motivo || "Incidencia") + "</span>";
                    } else {
                        estatus = "<span class='badge-ok'>OK</span>";
                    }
                    const refActual = (f.REFERENCIA || f.REFERENCIA_ORIGINAL || "-").toString();
                    const refArchivo = (f.REFERENCIA_ORIGINAL || "").toString().trim();
                    const referenciaHtml = '<div class="ci-ref-cell"><div class="ci-ref-nueva">' + refActual + "</div>"
                        + (refArchivo !== "" && refArchivo !== refActual.trim()
                            ? '<div class="ci-ref-ant">Ref. en archivo: ' + refArchivo + "</div>"
                            : "")
                        + "</div>";
                    return [
                        f.FECHA_FMT || f.FECHA || "-",
                        referenciaHtml,
                        '<span class="celda-principal">' + (f.CDGNS || "-") + "</span>",
                        f.CICLO || "-",
                        formateaMoneda(f.MONTO),
                        estatus
                    ];
                });
                actualizaDatosTabla(idTablaPreview, datos);
            };

            const renderDesglosePreview = (filas, selector) => {
                const box = $(selector || "#desglose-preview-fechas");
                if (!box.length) return;

                const mapa = {};
                (filas || []).forEach((f) => {
                    const clave = f.FECHA || "";
                    const etiqueta = f.FECHA_FMT || f.FECHA || "-";
                    if (!mapa[clave]) {
                        mapa[clave] = { etiqueta: etiqueta, registros: 0, monto: 0, incidencias: 0 };
                    }
                    mapa[clave].registros++;
                    mapa[clave].monto += parseFloat(f.MONTO) || 0;
                    if (Number(f.INCIDENCIA) === 1) {
                        mapa[clave].incidencias++;
                    }
                });
                const dias = Object.keys(mapa).sort();
                if (dias.length <= 1) {
                    box.hide().empty();
                    return;
                }

                const head = $("<div>").addClass("ci-desglose-head")
                    .append($("<i>").addClass("fa fa-calendar"))
                    .append(document.createTextNode(" Desglose por día"));

                const tabla = $("<table>").addClass("ci-desglose-tabla");
                tabla.append(
                    $("<thead>").append(
                        $("<tr>")
                            .append($("<th>").text("Fecha"))
                            .append($("<th>").addClass("num").text("Registros"))
                            .append($("<th>").addClass("num").text("Monto"))
                            .append($("<th>").addClass("num").text("Incidencias"))
                    )
                );
                const tbody = $("<tbody>");
                let totReg = 0;
                let totMonto = 0;
                let totInc = 0;
                dias.forEach((d) => {
                    const row = mapa[d];
                    totReg += row.registros;
                    totMonto += row.monto;
                    totInc += row.incidencias;
                    const tr = $("<tr>");
                    if (row.incidencias > 0) tr.addClass("has-incidencias");
                    tr.append($("<td>").text(row.etiqueta));
                    tr.append($("<td>").addClass("num").text(row.registros));
                    tr.append($("<td>").addClass("num").text(formateaMoneda(row.monto)));
                    tr.append($("<td>").addClass("num").text(row.incidencias));
                    tbody.append(tr);
                });

                const trTot = $("<tr>").addClass("ci-desglose-total");
                if (totInc > 0) trTot.addClass("has-incidencias");
                trTot.append($("<td>").text("Total"));
                trTot.append($("<td>").addClass("num").text(totReg));
                trTot.append($("<td>").addClass("num").text(formateaMoneda(totMonto)));
                trTot.append($("<td>").addClass("num").text(totInc));
                tbody.append(trTot);
                tabla.append(tbody);

                box.empty()
                    .append(head)
                    .append($("<div>").addClass("ci-desglose-wrap").append(tabla))
                    .show();
            };

            const renderCeldaMulti = (desglose, campo, fallbackHtml, formatear) => {
                const dias = Array.isArray(desglose) ? desglose : [];
                if (dias.length <= 1) {
                    return fallbackHtml;
                }
                const lineas = dias.map((d) => {
                    let valor = d[campo];
                    if (typeof formatear === "function") {
                        valor = formatear(valor);
                    }
                    return '<div class="ci-multi-line">' + (valor == null || valor === "" ? "-" : valor) + "</div>";
                }).join("");
                return '<div class="ci-multi-stack">' + lineas + "</div>";
            };

            const renderReferenciaDetalle = (f) => {
                const actual = (f.REFERENCIA || f.referencia || "-").toString();
                const original = (f.REFERENCIA_ORIGINAL || f.referencia_original || "").toString().trim();
                const quien = (f.CDGPE_CORRIGE || f.cdgpe_corrige || "").toString().trim();
                const cuando = (f.F_CORRIGE_REF_FMT || f.f_corrige_ref_fmt || "").toString().trim();
                const huboCorreccion = quien !== "" || cuando !== "" || (original !== "" && original !== actual);

                let html = '<div class="ci-ref-cell">';
                html += '<div class="ci-ref-nueva">' + actual + "</div>";
                if (huboCorreccion && original !== "" && original !== actual) {
                    html += '<div class="ci-ref-ant">Ref. en archivo: ' + original + "</div>";
                }
                if (quien !== "" || cuando !== "") {
                    html += '<div class="ci-ref-meta">Corregido'
                        + (quien ? " por " + quien : "")
                        + (cuando ? " · " + cuando : "")
                        + "</div>";
                }
                html += "</div>";
                return html;
            };

            const claveExport = (f) => (f.ARCHIVO || "") + "|" + (f.ID_LOTE_IMPORTACION != null ? f.ID_LOTE_IMPORTACION : "");

            const actualizaBotonExportar = () => {
                const n = seleccionExport.size;
                $("#exp_contador").text(n > 0 ? "(" + n + ")" : "");
                $("#btn_exportar_pagos").prop("disabled", cierreEnProceso || n === 0);
                $("#exp_todos").prop("checked", historialActual.length > 0 && n === historialActual.length);
            };

            const renderEstadoCierre = (f) => {
                const total = parseInt(f.REGISTROS, 10) || 0;
                const procesados = parseInt(f.PROCESADOS, 10) || 0;
                if (procesados === 0) return "<span class='ci-estado-cierre ci-estado-pendiente'>Pendiente de cierre</span>";
                if (procesados >= total) return "<span class='ci-estado-cierre ci-estado-procesado'><i class='fa fa-check'></i> Procesado en cierre</span>";
                return "<span class='ci-estado-cierre ci-estado-parcial'>Procesado parcial (" + procesados + " de " + total + ")</span>";
            };

            const cargarHistorial = () => {
                $.getJSON("/Pagos/ListarHistorial/", (res) => {
                    if (!res || !res.success) return;
                    historialActual = res.datos || [];
                    const vigentes = new Set(historialActual.map(claveExport));
                    [...seleccionExport].forEach((k) => { if (!vigentes.has(k)) seleccionExport.delete(k); });
                    const datos = historialActual.map((f) => {
                        const archivo = f.ARCHIVO || "";
                        const idLote = f.ID_LOTE_IMPORTACION != null ? f.ID_LOTE_IMPORTACION : (f.ID_IMPORTACION != null ? f.ID_IMPORTACION : "");
                        const clave = claveExport(f);
                        const chk = "<input type='checkbox' class='chk-export' title='Incluir en la exportación' value='"
                            + String(clave).replace(/&/g, "&amp;").replace(/'/g, "&#39;") + "'"
                            + (seleccionExport.has(clave) ? " checked" : "") + ">";
                        const puedeEliminar = parseInt(f.PUEDE_ELIMINAR, 10) === 1;
                        const desglose = f.DESGLOSE || [];
                        const multi = desglose.length > 1 || parseInt(f.NUM_FECHAS, 10) > 1;
                        const btnVer = "<button type='button' class='btn btn-info btn-xs btn-ver-importacion' " +
                            "data-archivo='" + String(archivo).replace(/'/g, "&#39;") + "' " +
                            "data-id='" + idLote + "' title='Ver registros'>" +
                            "<i class='fa fa-list'></i> Ver</button>";
                        const btnEliminar = puedeEliminar
                            ? " <button type='button' class='btn btn-danger btn-xs btn-eliminar-importacion' " +
                              "data-archivo='" + String(archivo).replace(/'/g, "&#39;") + "' " +
                              "data-id='" + idLote + "' title='Eliminar archivo'>" +
                              "<i class='fa fa-trash'></i> Eliminar</button>"
                            : "";
                        const fechaHtml = multi
                            ? renderCeldaMulti(desglose, "FECHA_FMT", '<span class="ci-multi-label">Múltiples fechas</span>')
                            : (f.FECHA_PAGO || "-");
                        const registrosHtml = multi
                            ? renderCeldaMulti(desglose, "REGISTROS", f.REGISTROS || 0)
                            : (f.REGISTROS || 0);
                        const montoHtml = multi
                            ? renderCeldaMulti(desglose, "MONTO", formateaMoneda(f.MONTO_TOTAL), formateaMoneda)
                            : formateaMoneda(f.MONTO_TOTAL);
                        const incidenciasHtml = multi
                            ? renderCeldaMulti(desglose, "INCIDENCIAS", f.INCIDENCIAS || 0)
                            : (f.INCIDENCIAS || 0);
                        const archivoHtml = '<span class="celda-principal">' + (archivo || "-") + "</span>"
                            + (f.CORRESPONSAL ? '<span class="celda-secundaria">' + f.CORRESPONSAL + "</span>" : "");
                        return [
                            chk,
                            archivoHtml,
                            fechaHtml,
                            registrosHtml,
                            montoHtml,
                            incidenciasHtml,
                            f.FECHA_CARGA || f.F_IMPORTACION || "-",
                            '<div class="ci-accion-cell">' + btnVer + btnEliminar + "</div>" + renderEstadoCierre(f)
                        ];
                    });
                    actualizaDatosTabla(idTablaHistorial, datos);
                    actualizaBotonExportar();
                });
            };

            const verDetalleImportacion = (archivo, idLote) => {
                if (bloqueadoPorCierre()) return;
                if (!archivo) return showWarning("No se pudo identificar el archivo.");
                swal({ text: "Cargando registros...", icon: "/img/wait.gif", button: false, closeOnClickOutside: false, closeOnEsc: false });
                $.getJSON("/Pagos/DetalleImportacion/", { archivo: archivo, id_lote_importacion: idLote || "" }, (res) => {
                    swal.close();
                    if (!res.success) return showError(res.mensaje || "No se pudieron cargar los registros.");
                    const data = res.datos || {};
                    const filas = data.registros || [];
                    let montoTotal = 0;
                    let incidencias = 0;
                    filas.forEach((f) => {
                        montoTotal += parseFloat(f.MONTO) || 0;
                        if (parseInt(f.INCIDENCIA, 10) === 1) incidencias++;
                    });
                    $("#detalle_archivo_nombre").text(data.archivo || archivo);
                    let resumen = " · Monto total: " + formateaMoneda(montoTotal);
                    if (incidencias > 0) {
                        resumen += " · " + incidencias + " incidencia" + (incidencias === 1 ? "" : "s");
                    }
                    $("#detalle_resumen").text(resumen);
                    const datos = filas.map((f) => {
                        const estatus = parseInt(f.INCIDENCIA, 10) === 1
                            ? "<span class='badge-revisar'>Incidencia</span>"
                            : "<span class='badge-ok'>OK</span>";
                        return [
                            f.FECHA_FMT || f.FECHA || "-",
                            renderReferenciaDetalle(f),
                            '<span class="celda-principal">' + (f.CDGNS || "-") + "</span>",
                            f.CICLO || "-",
                            formateaMoneda(f.MONTO),
                            estatus
                        ];
                    });
                    actualizaDatosTabla(idTablaDetalle, datos);
                    $("#modalDetalleImportacion").modal("show");
                }).fail(() => { swal.close(); showError("Error al consultar el detalle."); });
            };

            const eliminarImportacion = async (archivo, idLote) => {
                if (bloqueadoPorCierre()) return;
                if (!archivo) return showWarning("No se pudo identificar el archivo.");
                const ok = await confirmarMovimiento(
                    "Eliminar importación",
                    "Se eliminarán todos los pagos del archivo \"" + archivo + "\". Solo es posible si ninguno fue procesado en el cierre. ¿Desea continuar?"
                );
                if (!ok) return;

                consultaServidor("/Pagos/EliminarImportacion/", {
                    archivo: archivo,
                    id_lote_importacion: idLote || ""
                }, (res) => {
                    if (!res.success) return showError(res.mensaje || "No se pudo eliminar.");
                    showSuccess(res.mensaje).then(() => {
                        cargarHistorial();
                        cargarIncidencias();
                    });
                });
            };

            const cargarIncidencias = () => {
                $.getJSON("/Pagos/ListarIncidencias/", (res) => {
                    if (!res.success) return;
                    const datos = (res.datos || []).map((f) => {
                        const btn = parseInt(f.PROCESADO, 10) === 1
                            ? "<span class='badge-duplicado'>Procesada en cierre</span>"
                            : "<button type='button' class='btn btn-warning btn-xs btn-corregir' " +
                            "data-fecha='" + (f.FECHA || "") + "' data-secuencia='" + (f.SECUENCIA || "") + "' " +
                            "data-referencia='" + String(f.REFERENCIA || "").replace(/'/g, "&#39;") + "' " +
                            "data-monto='" + (f.MONTO || "") + "' " +
                            "data-archivo='" + String(f.ARCHIVO || "").replace(/'/g, "&#39;") + "' " +
                            "data-id='" + (f.ID_LOTE_IMPORTACION != null ? f.ID_LOTE_IMPORTACION : "") + "'>" +
                            "<i class='fa fa-edit'></i> Corregir</button>";
                        // ISO|DD/MM/YYYY: DataTables ordena por ISO (cronológico), se muestra DD/MM/YYYY.
                        const fechaCelda = (f.FECHA || "") + "|" + (f.FECHA_FMT || f.FECHA || "-");
                        return [
                            fechaCelda,
                            '<span class="celda-principal">' + (f.REFERENCIA || "-") + "</span>",
                            '<span class="celda-principal">' + (f.CDGNS || "-") + "</span>",
                            f.CICLO || "-",
                            formateaMoneda(f.MONTO),
                            '<span class="celda-secundaria">' + (f.ARCHIVO || "-") + "</span>",
                            btn
                        ];
                    });
                    actualizaDatosTabla(idTablaIncidencias, datos);
                });
            };

            const previsualizar = () => {
                if (bloqueadoPorCierre()) return;
                const archivo = $("#archivo_layout")[0].files[0];
                const corresponsal = $("#corresponsal").val();
                if (!archivo) return showWarning("Seleccione un archivo.");
                if (!corresponsal) return showWarning("Seleccione el corresponsal.");

                const fd = new FormData();
                fd.append("archivo", archivo);
                fd.append("corresponsal", corresponsal);

                swal({ text: "Leyendo archivo...", icon: "/img/wait.gif", button: false, closeOnClickOutside: false, closeOnEsc: false });
                $.ajax({
                    url: "/Pagos/PrevisualizarImportacion/",
                    type: "POST",
                    data: fd,
                    processData: false,
                    contentType: false,
                    success: (res) => {
                        swal.close();
                        try { res = typeof res === "string" ? JSON.parse(res) : res; } catch (e) { return showError("Error al procesar respuesta."); }
                        const data = res.datos || null;
                        if (data && data.filas) {
                            previewActual = data;
                            const inc = data.incidencias || 0;
                            const dup = data.duplicados || 0;
                            let montoTotal = 0;
                            (data.filas || []).forEach((f) => { montoTotal += parseFloat(f.MONTO) || 0; });
                            let resumen = "Monto total: " + formateaMoneda(montoTotal);
                            if (inc) resumen += " · " + inc + " incidencia" + (inc === 1 ? "" : "s");
                            if (dup) resumen += " · " + dup + " duplicado" + (dup === 1 ? "" : "s");
                            $("#resumen-preview").text(resumen);
                            renderPreview(data.filas || []);
                            renderDesglosePreview(data.filas || []);
                            $("#btn_confirmar").prop("disabled", !res.success || dup > 0);
                            $("#modalPreviewImportacion").modal("show");
                        }
                        if (!res.success) {
                            return showError(res.mensaje || "No se pudo leer el archivo.");
                        }
                        if ((data.duplicados || 0) > 0) {
                            showWarning("Hay " + data.duplicados + " pago(s) que ya existen en el sistema. No se puede confirmar la importación.");
                        } else if ((data.incidencias || 0) > 0) {
                            showWarning("Hay " + data.incidencias + " registro(s) con referencia no identificada. Se importarán con crédito 000000 para revisión posterior.");
                        }
                    },
                    error: () => { swal.close(); showError("Error al previsualizar el archivo."); }
                });
            };

            const confirmar = async () => {
                if (bloqueadoPorCierre()) return;
                if (!previewActual) return showWarning("Primero previsualice el archivo.");
                if ((previewActual.duplicados || 0) > 0) {
                    return showError("No se puede importar: hay pagos que ya existen en el sistema.");
                }
                const ok = await confirmarMovimiento(
                    "Confirmar importación",
                    "Se registrarán " + (previewActual.total || 0) + " pagos para el proceso de cierre. ¿Desea continuar?"
                );
                if (!ok) return;

                const archivo = $("#archivo_layout")[0].files[0];
                const corresponsal = $("#corresponsal").val();
                const fd = new FormData();
                fd.append("archivo", archivo);
                fd.append("corresponsal", corresponsal);

                swal({ text: "Importando pagos...", icon: "/img/wait.gif", button: false, closeOnClickOutside: false, closeOnEsc: false });
                $.ajax({
                    url: "/Pagos/ConfirmarImportacion/",
                    type: "POST",
                    data: fd,
                    processData: false,
                    contentType: false,
                    success: (res) => {
                        swal.close();
                        try { res = typeof res === "string" ? JSON.parse(res) : res; } catch (e) { return showError("Error al procesar respuesta."); }
                        if (!res.success) return showError(res.mensaje || "No se pudo importar.");
                        showSuccess(res.mensaje).then(() => {
                            $("#archivo_layout").val("");
                            $("#modalPreviewImportacion").modal("hide");
                            previewActual = null;
                            $("#btn_confirmar").prop("disabled", true);
                            cargarHistorial();
                            cargarIncidencias();
                        });
                    },
                    error: () => { swal.close(); showError("Error al importar pagos."); }
                });
            };

            const formateaFechaIso = (iso) => {
                const p = String(iso || "").split("-");
                return p.length === 3 ? p[2] + "/" + p[1] + "/" + p[0] : (iso || "");
            };

            const aplicarBloqueoCierre = () => {
                const b = cierreEnProceso;
                $("body").toggleClass("ci-cierre-en-proceso", b);
                $("#corresponsal, #archivo_layout, #btn_previsualizar, #fecha_cierre, #btn_procesar_cierre, #btn_guardar_correccion, #corr_tipo, #corr_credito, #corr_ciclo, #corr_buscar_grupo, #btn_buscar_grupo, #fechaConsulta, #btnConsultar, #btnAplicarPagos, #glBuscar, #glCredito, #glFechaAplicacion, #glRegistrar, #btnAplicarPdi, #chkTodosAplicar")
                    .prop("disabled", b);
                $(".cd-post-opcion, .cd-aplicar-pdi, .cd-ver-bitacora, .cd-ver-resumen, .cd-sel-apl").prop("disabled", b);
                actualizaBotonExportar();
                if (b) {
                    $("#modalPreviewImportacion, #modalCorregirIncidencia, #modalDetalleImportacion, #modalAplicarPdi, #modalResultadoProceso").modal("hide");
                    previewActual = null;
                    $("#btn_confirmar").prop("disabled", true);
                    muestraAvisoEjecucion();
                    $("#btn_procesar_cierre").html("<i class='fa fa-spinner fa-spin'></i> Procesando...");
                } else {
                    clearTimeout(timerTranscurrido);
                    $("#alertaEjecucion").hide();
                    $("#tiempoEstimado").html("");
                    $("#btn_procesar_cierre").html("<i class='fa fa-cogs'></i> Procesar cierre");
                }
            };

            const escHtml = (s) => {
                const d = document.createElement("div");
                d.textContent = s == null ? "" : String(s);
                return d.innerHTML;
            };

            const htmlTiempoEstimadoCierre = () => {
                const estimado = parseInt(estadoCierre.tiempo_estimado, 10) || 0;
                if (!(estimado > 0)) return "";
                const limite = estimado * 2;
                return "<p>Tiempo estimado de finalización: <b>" + estimado + "</b> minutos.</p>"
                    + "<p>Si demora más de <b>" + limite + "</b> minutos, comuníquese con desarrollo.</p>";
            };

            const getTiempoTranscurrido = (diferencia) => {
                const horas = Math.floor(diferencia / 3600);
                const minutos = Math.floor((diferencia % 3600) / 60);
                const segundos = diferencia % 60;
                return String(horas).padStart(2, "0") + ":" + String(minutos).padStart(2, "0") + ":" + String(segundos).padStart(2, "0");
            };

            const actualizaTiempoTranscurrido = (diferencia) => {
                clearTimeout(timerTranscurrido);
                timerTranscurrido = setTimeout(() => {
                    diferencia++;
                    $("#transcurrido").html(getTiempoTranscurrido(diferencia));
                    actualizaTiempoTranscurrido(diferencia);
                }, 1000);
            };

            const muestraAvisoEjecucion = () => {
                if (!estadoCierre.inicio) {
                    clearTimeout(timerTranscurrido);
                    $("#tiempoEstimado").html("<p>El cierre se está iniciando. El aviso se mostrará cuando el procedimiento registre actividad en bitácora.</p>");
                    $("#alertaEjecucion").show();
                    return;
                }
                const diferencia = Math.max(0, parseInt(estadoCierre.segundos, 10) || 0);
                let mensaje = "<p>El proceso de cierre diario se encuentra en ejecución desde el " + escHtml(estadoCierre.inicio)
                    + " por el usuario <b>" + escHtml(estadoCierre.usuario || "-") + "</b>.</p>";
                mensaje += htmlTiempoEstimadoCierre();
                mensaje += "<p>Tiempo transcurrido: <b id='transcurrido'>" + getTiempoTranscurrido(diferencia) + "</b></p>";
                $("#tiempoEstimado").html(mensaje);
                $("#alertaEjecucion").show();
                actualizaTiempoTranscurrido(diferencia);
            };

            const finalizarCierre = () => {
                const fecha = fechaCierreProceso;
                cierreEnProceso = false;
                fechaCierreProceso = null;
                aplicarBloqueoCierre();
                if (estadoCierre.fecha_sugerida) $("#fecha_cierre").val(estadoCierre.fecha_sugerida);
                cargarHistorial();
                cargarIncidencias();
                if (typeof window.refrescarHistoricoCierreDia === "function") window.refrescarHistoricoCierreDia();
                if (typeof window.refrescarOperativosCierreDia === "function") window.refrescarOperativosCierreDia();
                if (!fecha) return;

                $.getJSON("/Pagos/ResultadoCierre/", { fecha: fecha }, (res) => {
                    if (!res || !res.success) return showError((res && res.mensaje) || "No se pudo consultar el resultado del cierre.");
                    const d = res.datos || {};
                    if (d.exito) {
                        showSuccess("El cierre del día " + formateaFechaIso(fecha) + " concluyó correctamente. El resumen se envía por correo.");
                    } else {
                        showError("El cierre del día " + formateaFechaIso(fecha) + " no se completó: " + (d.mensaje || "error desconocido"));
                    }
                }).fail(() => showError("No se pudo consultar el resultado del cierre."));
            };

            const programarConsultaCierre = () => {
                clearTimeout(timerCierre);
                timerCierre = setTimeout(consultarEstadoCierre, cierreEnProceso ? 4000 : 20000);
            };

            const consultarEstadoCierre = () => {
                $.getJSON("/Pagos/EstadoCierre/", (res) => {
                    if (!res || !res.success) return;
                    const estabaEnProceso = cierreEnProceso;
                    estadoCierre = res.datos || {};
                    if (estadoCierre.ejecutando) {
                        cierreEnProceso = true;
                        fechaCierreProceso = estadoCierre.fecha || fechaCierreProceso;
                        aplicarBloqueoCierre();
                    } else if (estabaEnProceso) {
                        finalizarCierre();
                    }
                }).always(programarConsultaCierre);
            };

            const procesarCierre = () => {
                if (bloqueadoPorCierre()) return;
                const fecha = $("#fecha_cierre").val();
                if (!fecha) return showWarning("Seleccione la fecha del cierre.");

                consultaServidor("/Pagos/ValidacionPreviaCierre/", { fecha: fecha }, async (res) => {
                    if (!res.success) return showError(res.mensaje || "No es posible procesar el cierre.");
                    const d = res.datos || {};
                    if (d.yaEjecutado && !d.puedeRegenerar) {
                        return showError("El cierre de ese día ya fue ejecutado. Solo un administrador puede regenerarlo.");
                    }

                    const pagos = parseInt(d.REGISTROS, 10) || 0;
                    const avisoPagos = pagos === 0
                        ? "No hay pagos registrados para el día " + d.fecha_fmt + ". "
                        : "Hay " + pagos + " pago" + (pagos === 1 ? "" : "s") + " registrado" + (pagos === 1 ? "" : "s") + " por " + formateaMoneda(d.MONTO) + ". ";

                    if (d.yaEjecutado) {
                        const okRegenerar = await confirmarMovimiento(
                            "Regenerar cierre",
                            avisoPagos + "El cierre del día " + d.fecha_fmt + " ya fue procesado. ¿Desea regenerar? Se eliminarán los registros y se crearán nuevos. Esta acción no se puede deshacer."
                        );
                        if (!okRegenerar) return;
                        const pass = await swal({
                            text: "Ingrese su contraseña para confirmar la regeneración del cierre:",
                            content: { element: "input", attributes: { type: "password", placeholder: "Contraseña" } },
                            buttons: ["Cancelar", "Confirmar"]
                        });
                        if (!pass) return;
                        consultaServidor("/Pagos/ValidarPasswordCierreDiario/", { password: pass }, (rp) => {
                            if (!rp.success) return showError(rp.mensaje || "Contraseña incorrecta.");
                            iniciarCierre(fecha, true);
                        });
                        return;
                    }

                    const ok = await confirmarMovimiento(
                        pagos === 0 ? "Fecha sin pagos registrados" : "Procesar cierre de día",
                        avisoPagos + (pagos === 0 ? "¿Desea procesar el cierre de todos modos?" : "¿Desea procesar el cierre del día " + d.fecha_fmt + "?")
                        + " Mientras el cierre se procesa no se podrá realizar ninguna acción en esta pantalla."
                    );
                    if (!ok) return;
                    iniciarCierre(fecha, false);
                });
            };

            const iniciarCierre = (fecha, regenerar) => {
                const payload = { fecha: fecha };
                if (regenerar) payload.regenerar = "1";
                consultaServidor("/Pagos/ProcesaCierreDia/", payload, (r) => {
                    if (!r.success) return showError(r.mensaje || "No se pudo iniciar el cierre.");
                    cierreEnProceso = true;
                    fechaCierreProceso = fecha;
                    estadoCierre = Object.assign({}, estadoCierre, { ejecutando: true, fecha: fecha, usuario: (r.datos || {}).usuario || null, inicio: null });
                    aplicarBloqueoCierre();
                    programarConsultaCierre();
                    showSuccess(r.mensaje);
                });
            };

            const opcionesTabla = () => ({
                pageLength: 10,
                lengthMenu: [[10, 25, 50, -1], [10, 25, 50, "Todos"]],
                order: [],
                autoWidth: false,
                language: {
                    emptyTable: "No hay datos disponibles",
                    paginate: { previous: "Anterior", next: "Siguiente" },
                    info: "Mostrando de _START_ a _END_ de _TOTAL_ registros",
                    infoEmpty: "Sin registros para mostrar",
                    zeroRecords: "No se encontraron registros",
                    lengthMenu: "Mostrar _MENU_ registros por página",
                    search: "Buscar:"
                }
            });

            $(document).ready(function () {
                $("#" + idTablaPreview).DataTable(opcionesTabla());
                $("#" + idTablaHistorial).DataTable({
                    ...opcionesTabla(),
                    order: [[6, "desc"]],
                    columnDefs: [
                        { orderable: false, targets: [0, 7] },
                        { className: "ci-col-check", targets: 0 }
                    ]
                });
                $("#" + idTablaIncidencias).DataTable({
                    ...opcionesTabla(),
                    order: [[0, "desc"]],
                    columnDefs: [{
                        targets: 0,
                        render: (data, type) => {
                            const parts = String(data == null ? "" : data).split("|");
                            if (type === "sort" || type === "type") return parts[0] || "";
                            return parts[1] || parts[0] || "-";
                        }
                    }, { orderable: false, targets: 6 }]
                });
                $("#" + idTablaDetalle).DataTable(opcionesTabla());

                $("#btn_previsualizar").click(previsualizar);
                $("#btn_confirmar").click(confirmar);

                $(document).on("click", ".btn-ver-importacion", function () {
                    verDetalleImportacion($(this).data("archivo"), $(this).data("id"));
                });

                $(document).on("click", ".btn-eliminar-importacion", function () {
                    eliminarImportacion($(this).data("archivo"), $(this).data("id"));
                });

                $("#modalPreviewImportacion").on("shown.bs.modal", function () {
                    const dt = $("#" + idTablaPreview).DataTable();
                    if (dt) dt.columns.adjust();
                });

                $("#modalDetalleImportacion").on("shown.bs.modal", function () {
                    const dt = $("#" + idTablaDetalle).DataTable();
                    if (dt) dt.columns.adjust();
                });
                $("#corresponsal").change(() => {
                    const c = $("#corresponsal").val();
                    let ext = "";
                    if (c === "OXXO") ext = ".dat";
                    else if (c === "PAYCASH") ext = ".csv";
                    else if (c === "BANCOPPEL") ext = ".xls,.xlsx";
                    $("#archivo_layout").attr("accept", ext);
                    $("#hint-extension").text(ext ? "Extensiones: " + ext : "");
                });

                const limpiarGrupoIncidencia = () => {
                    $("#corr_grupo_info").hide();
                    $("#corr_grupo_nombre").text("—");
                    $("#corr_grupo_aviso").hide().text("");
                    $("#corr_buscar_grupo").val("");
                    $("#corr_grupos_resumen").text("");
                    $("#tablaGruposIncidencia tbody").empty();
                    $("#corr_grupos_resultados").hide();
                };

                const mostrarAvisoGrupo = (texto) => {
                    const aviso = $("#corr_grupo_aviso");
                    if (!texto) {
                        aviso.hide().text("");
                        return;
                    }
                    aviso.text(texto).show();
                };

                const mostrarGrupoIncidencia = (nombre) => {
                    if (!nombre) {
                        $("#corr_grupo_info").hide();
                        $("#corr_grupo_nombre").text("—");
                        return;
                    }
                    mostrarAvisoGrupo("");
                    $("#corr_grupo_nombre").text(nombre);
                    $("#corr_grupo_info").show();
                };

                let timerGrupoCredito = null;
                const consultarGrupoPorCredito = () => {
                    const credito = ($("#corr_credito").val() || "").replace(/\D/g, "");
                    if (credito.length !== 6) {
                        mostrarGrupoIncidencia("");
                        mostrarAvisoGrupo("");
                        return;
                    }
                    $.ajax({
                        url: "/Pagos/ConsultaGrupoCreditoIncidencia/",
                        type: "POST",
                        dataType: "json",
                        data: { credito }
                    }).done((res) => {
                        if (!res || !res.success || !res.datos) {
                            mostrarGrupoIncidencia("");
                            mostrarAvisoGrupo("No se encontró el crédito.");
                            return;
                        }
                        mostrarGrupoIncidencia(res.datos.NOMBRE || "");
                    }).fail(() => {
                        mostrarGrupoIncidencia("");
                        mostrarAvisoGrupo("No se pudo consultar el crédito.");
                    });
                };

                const buscarGruposIncidencia = () => {
                    const nombre = ($("#corr_buscar_grupo").val() || "").trim();
                    if (nombre.length < 2) {
                        return showWarning("Capture al menos 2 caracteres del nombre del grupo.");
                    }
                    consultaServidor("/Pagos/BuscarGruposIncidencia/", { nombre }, (res) => {
                        const caja = $("#corr_grupos_resultados").show();
                        const tbody = $("#tablaGruposIncidencia tbody").empty();
                        if (!res.success) {
                            $("#corr_grupos_resumen").text(res.mensaje || "Sin coincidencias.");
                            return;
                        }
                        const filas = (res.datos && res.datos.filas) || [];
                        $("#corr_grupos_resumen").text(filas.length
                            ? ("Se encontraron " + filas.length + " coincidencia(s). Seleccione un crédito.")
                            : "No se encontraron coincidencias.");
                        filas.forEach((f) => {
                            const tr = $("<tr></tr>");
                            tr.append($("<td class='celda-principal'></td>").text(f.CDGNS || ""));
                            tr.append($("<td class='ci-corr-ciclo'></td>").text(f.CICLO || "—"));
                            tr.append($("<td></td>").text(f.SUCURSAL || "—"));
                            const btn = $("<button type='button' class='btn btn-xs btn-primary ci-corr-usar'></button>")
                                .attr("data-credito", f.CDGNS || "")
                                .attr("data-ciclo", f.CICLO || "")
                                .attr("data-nombre", f.NOMBRE || "")
                                .html("<i class='fa fa-check'></i> Usar");
                            tr.append($("<td class='text-center'></td>").append(btn));
                            tbody.append(tr);
                        });
                    });
                };

                $(document).on("click", ".btn-corregir", function () {
                    if (bloqueadoPorCierre()) return;
                    const fecha = $(this).data("fecha");
                    const secuencia = $(this).data("secuencia");
                    const referencia = $(this).data("referencia");
                    const monto = $(this).data("monto");
                    const archivo = $(this).data("archivo") || "";
                    const idLote = $(this).data("id") || "";
                    $("#corr_fecha").val(fecha);
                    $("#corr_secuencia").val(secuencia);
                    $("#corr_referencia").text(referencia);
                    $("#corr_monto").text(formateaMoneda(monto));
                    $("#corr_tipo").val("P");
                    $("#corr_credito").val("");
                    $("#corr_ciclo").val("");
                    limpiarGrupoIncidencia();
                    $("#modalCorregirIncidencia")
                        .data("archivo", archivo)
                        .data("id-lote", idLote)
                        .modal("show");
                });

                $("#corr_credito").on("input", function () {
                    clearTimeout(timerGrupoCredito);
                    timerGrupoCredito = setTimeout(consultarGrupoPorCredito, 350);
                });

                $("#btn_buscar_grupo").on("click", buscarGruposIncidencia);
                $("#corr_buscar_grupo").on("keypress", (e) => {
                    if (e.key === "Enter") {
                        e.preventDefault();
                        buscarGruposIncidencia();
                    }
                });

                $("#corr_grupos_resultados").on("click", ".ci-corr-usar", function () {
                    // attr (no .data) para conservar ceros a la izquierda en crédito/ciclo
                    const credito = String($(this).attr("data-credito") || "");
                    const ciclo = String($(this).attr("data-ciclo") || "");
                    const nombre = String($(this).attr("data-nombre") || "");
                    $("#corr_credito").val(credito);
                    $("#corr_ciclo").val(ciclo);
                    mostrarGrupoIncidencia(nombre);
                    $("#corr_grupos_resultados").hide();
                    $("#tablaGruposIncidencia tbody").empty();
                    $("#corr_grupos_resumen").text("");
                    if (ciclo) {
                        $("#btn_guardar_correccion").focus();
                    } else {
                        $("#corr_ciclo").focus();
                    }
                });

                $("#btn_guardar_correccion").click(async () => {
                    if (bloqueadoPorCierre()) return;
                    const credito = ($("#corr_credito").val() || "").trim();
                    const ciclo = ($("#corr_ciclo").val() || "").trim();
                    const tipoRegistro = $("#corr_tipo").val();
                    const tipoTexto = $("#corr_tipo option:selected").text().toLowerCase();
                    const grupoNombre = ($("#corr_grupo_nombre").text() || "").trim();
                    if (!credito || !ciclo) {
                        return showWarning("Capture el crédito y el ciclo.");
                    }
                    const detalleGrupo = grupoNombre && grupoNombre !== "—" ? (" (" + grupoNombre + ")") : "";
                    const ok = await confirmarMovimiento(
                        "Confirmar corrección",
                        "Se actualizará el registro como " + tipoTexto + " con crédito " + credito + detalleGrupo + " y ciclo " + ciclo + ". ¿Desea continuar?"
                    );
                    if (!ok) return;

                    const datos = {
                        fecha: $("#corr_fecha").val(),
                        secuencia: $("#corr_secuencia").val(),
                        tipo_registro: tipoRegistro,
                        credito: credito,
                        ciclo: ciclo
                    };
                    consultaServidor("/Pagos/CorregirIncidencia/", datos, (res) => {
                        if (!res.success) return showError(res.mensaje);
                        showSuccess(res.mensaje).then(() => {
                            $("#modalCorregirIncidencia").modal("hide");
                            cargarIncidencias();
                            cargarHistorial();
                        });
                    });
                });

                $("#" + idTablaHistorial).on("change", ".chk-export", function () {
                    if (this.checked) seleccionExport.add(this.value);
                    else seleccionExport.delete(this.value);
                    actualizaBotonExportar();
                });

                $("#exp_todos").on("click", (e) => e.stopPropagation()).change(function () {
                    seleccionExport.clear();
                    if (this.checked) historialActual.forEach((f) => seleccionExport.add(claveExport(f)));
                    $($("#" + idTablaHistorial).DataTable().rows().nodes()).find(".chk-export").prop("checked", this.checked);
                    actualizaBotonExportar();
                });

                $("#btn_exportar_pagos").click(() => {
                    if (bloqueadoPorCierre()) return;
                    if (!seleccionExport.size) return showWarning("Seleccione al menos un archivo.");
                    const params = new URLSearchParams();
                    seleccionExport.forEach((k) => params.append("lotes[]", k));
                    descargaExcel("/Pagos/ExportarPagos/?" + params.toString());
                });

                const hoy = new Date();
                $("#fecha_cierre")
                    .attr("max", hoy.getFullYear() + "-" + String(hoy.getMonth() + 1).padStart(2, "0") + "-" + String(hoy.getDate()).padStart(2, "0"))
                    .val(estadoCierre.fecha_sugerida || "");
                $("#btn_procesar_cierre").click(procesarCierre);
                aplicarBloqueoCierre();
                programarConsultaCierre();

                cargarHistorial();
                cargarIncidencias();
            });
        </script>
        HTML;

        $extraHeader = $this->GetExtraHeader('Cierre de día')
            . '<link href="/css/pagos-importar.css" rel="stylesheet">'
            . '<link href="/css/folios-tarjeta.css" rel="stylesheet">'
            . '<link href="/css/pagos-con-gl.css" rel="stylesheet">'
            . '<link href="/css/aplicacion-pagos.css" rel="stylesheet">'
            . '<link href="/css/cierre-dia.css" rel="stylesheet">';
        $extraFooter .= '<script src="/js/cierre-dia-tabs.js"></script>';
        View::set('header', $this->_contenedor->header($extraHeader));
        View::set('footer', $this->_contenedor->footer($extraFooter));
        View::render('pagos_importar');
    }

    public function PrevisualizarImportacion()
    {
        $this->procesarArchivo(function ($ruta, $nombre, $corresponsal) {
            return ImportacionPagosService::previsualizar($ruta, $nombre, $corresponsal);
        });
    }

    public function ConfirmarImportacion()
    {
        if ($bloqueo = CierreDiaService::respuestaSiEnEjecucion()) {
            echo json_encode($bloqueo);
            return;
        }
        $this->procesarArchivo(function ($ruta, $nombre, $corresponsal) {
            return ImportacionPagosService::confirmarImportacion($ruta, $nombre, $corresponsal, $this->__usuario);
        });
    }

    public function ListarIncidencias()
    {
        echo json_encode(ImportacionPagosService::listarIncidencias(
            $_GET['fecha_desde'] ?? null,
            $_GET['fecha_hasta'] ?? null
        ));
    }

    public function ListarHistorial()
    {
        echo json_encode(ImportacionPagosService::listarHistorial());
    }

    public function ExportarPagos()
    {
        $lotes = $_GET['lotes'] ?? [];
        $lotes = is_array($lotes) ? $lotes : [$lotes];

        $centrado = ['estilo' => \PHPSpreadsheet::GetEstilosExcel('centrado')];
        $texto = ['estilo' => \PHPSpreadsheet::GetEstilosExcel('texto_centrado')];
        $columnas = [
            \PHPSpreadsheet::ColumnaExcel('ARCHIVO', 'Archivo'),
            \PHPSpreadsheet::ColumnaExcel('CORRESPONSAL', 'Corresponsal', $centrado),
            \PHPSpreadsheet::ColumnaExcel('FECHA', 'Fecha de pago', ['estilo' => \PHPSpreadsheet::GetEstilosExcel('fecha')]),
            \PHPSpreadsheet::ColumnaExcel('REFERENCIA_ORIGINAL', 'Referencia en archivo', ['estilo' => \PHPSpreadsheet::GetEstilosExcel('texto_izquierda')]),
            \PHPSpreadsheet::ColumnaExcel('REFERENCIA', 'Referencia', $texto),
            \PHPSpreadsheet::ColumnaExcel('CDGNS', 'Crédito', $texto),
            \PHPSpreadsheet::ColumnaExcel('CICLO', 'Ciclo', $texto),
            \PHPSpreadsheet::ColumnaExcel('NOMBRE', 'Nombre'),
            \PHPSpreadsheet::ColumnaExcel('MONTO', 'Monto', ['estilo' => \PHPSpreadsheet::GetEstilosExcel('moneda'), 'total' => true]),
            \PHPSpreadsheet::ColumnaExcel('INCIDENCIA', 'Incidencia', $centrado),
            \PHPSpreadsheet::ColumnaExcel('CORREGIDO_POR', 'Corregido por', $centrado),
            \PHPSpreadsheet::ColumnaExcel('FECHA_CORRECCION', 'Fecha de corrección', $centrado),
            \PHPSpreadsheet::ColumnaExcel('EN_CIERRE', 'Considerado en cierre', $centrado),
            \PHPSpreadsheet::ColumnaExcel('FECHA_CARGA', 'Fecha de importación', $centrado),
        ];

        $filas = array_map(
            fn($fila) => array_map(fn($valor) => $valor ?? '', $fila),
            ImportacionPagosService::pagosExportacion($lotes)
        );
        \PHPSpreadsheet::DescargaExcel('Pagos importados Cultiva', 'Pagos', 'Pagos importados', $columnas, $filas);
    }

    public function DetalleImportacion()
    {
        echo json_encode(ImportacionPagosService::detalleImportacion([
            'archivo' => $_GET['archivo'] ?? ($_POST['archivo'] ?? ''),
            'id_lote_importacion' => $_GET['id_lote_importacion'] ?? ($_POST['id_lote_importacion'] ?? ($_GET['id_importacion'] ?? ($_POST['id_importacion'] ?? null))),
        ]));
    }

    public function EliminarImportacion()
    {
        if ($bloqueo = CierreDiaService::respuestaSiEnEjecucion()) {
            echo json_encode($bloqueo);
            return;
        }
        echo json_encode(ImportacionPagosService::eliminarImportacion([
            'archivo' => $_POST['archivo'] ?? ($_GET['archivo'] ?? ''),
            'id_lote_importacion' => $_POST['id_lote_importacion'] ?? ($_GET['id_lote_importacion'] ?? null),
        ]));
    }

    public function CorregirIncidencia()
    {
        if ($bloqueo = CierreDiaService::respuestaSiEnEjecucion()) {
            echo json_encode($bloqueo);
            return;
        }
        $datos = $_POST;
        $datos['usuario'] = $this->__usuario;
        echo json_encode(ImportacionPagosService::corregirIncidencia($datos));
    }

    public function ConsultaGrupoCreditoIncidencia()
    {
        echo json_encode(ImportacionPagosService::consultarGrupoPorCredito((string) ($_POST['credito'] ?? '')));
    }

    public function BuscarGruposIncidencia()
    {
        echo json_encode(ImportacionPagosService::buscarGruposPorNombre((string) ($_POST['nombre'] ?? '')));
    }

    public function EstadoCierre()
    {
        echo json_encode(CierreDiaService::estado());
    }

    public function ValidacionPreviaCierre()
    {
        echo json_encode(CierreDiaService::validacionPrevia((string) ($_POST['fecha'] ?? ''), (string) $this->__perfil));
    }

    /**
     * Doble verificación para regenerar un cierre ya ejecutado.
     */
    public function ValidarPasswordCierreDiario()
    {
        $ok = \App\models\Login::ValidaPassword($this->__usuario, (string) ($_POST['password'] ?? ''));
        echo json_encode(['success' => $ok, 'mensaje' => $ok ? 'Contraseña correcta.' : 'Contraseña incorrecta.']);
    }

    public function ProcesaCierreDia()
    {
        echo json_encode(CierreDiaService::procesar(
            (string) ($_POST['fecha'] ?? ''),
            (string) $this->__usuario,
            (string) $this->__perfil,
            !empty($_POST['regenerar'])
        ));
    }

    public function ResultadoCierre()
    {
        echo json_encode(CierreDiaService::resultado((string) ($_GET['fecha'] ?? '')));
    }

    public function ConsultaHistoricoCierre()
    {
        echo json_encode(CierreDiaService::historico((string) ($_POST['fecha'] ?? '')));
    }

    public function InformacionDiaCierre()
    {
        echo json_encode(CierreDiaService::obtenerResumenCierreDia((string) ($_POST['fecha'] ?? '')));
    }

    public function ConsultaPagosPostCierre()
    {
        try {
            $respuesta = AplicacionPagosService::consultar(trim((string) ($_POST['fecha'] ?? '')));
        } catch (\Throwable $e) {
            $respuesta = \Core\Model::Responde(false, 'Error al consultar los pagos pendientes.', null, $e->getMessage());
        }
        echo json_encode($respuesta);
    }

    public function ProcesaPagosPostCierre()
    {
        set_time_limit(0);
        if ($bloqueo = CierreDiaService::respuestaSiEnEjecucion()) {
            echo json_encode($bloqueo);
            return;
        }
        try {
            $claves = null;
            if (isset($_POST['claves']) && is_array($_POST['claves'])) {
                $claves = $_POST['claves'];
            } elseif (!empty($_POST['seleccion'])) {
                $claves = [];
            }
            $respuesta = AplicacionPagosService::procesar(
                trim((string) ($_POST['fecha'] ?? '')),
                (string) $this->__usuario,
                $claves
            );
        } catch (\Throwable $e) {
            $respuesta = \Core\Model::Responde(false, 'Error al procesar los pagos.', null, $e->getMessage());
        }
        echo json_encode($respuesta);
    }

    public function ConsultaPagosNoIdentificados()
    {
        echo json_encode(PagosNoIdentificadosService::consultar((string) ($_POST['fecha'] ?? '')));
    }

    public function AplicaPagoNoIdentificado()
    {
        set_time_limit(0);
        if ($bloqueo = CierreDiaService::respuestaSiEnEjecucion()) {
            echo json_encode($bloqueo);
            return;
        }
        echo json_encode(PagosNoIdentificadosService::aplicar([
            'fecha' => $_POST['fecha'] ?? '',
            'secuencia' => $_POST['secuencia'] ?? '',
            'credito' => $_POST['credito'] ?? '',
            'ciclo' => $_POST['ciclo'] ?? '',
            'tipo' => $_POST['tipo'] ?? '',
            'usuario' => (string) $this->__usuario,
        ]));
    }

    public function ConsultaLiquidacionGL()
    {
        echo json_encode(CreditosDao::ConsultaPagoGL(trim((string) ($_POST['credito'] ?? ''))));
    }

    public function AplicaLiquidacionGL()
    {
        if ($bloqueo = CierreDiaService::respuestaSiEnEjecucion()) {
            echo json_encode($bloqueo);
            return;
        }
        echo json_encode(CreditosDao::AplicarPagoGL([
            'credito' => $_POST['credito'] ?? '',
            'fecha_pago' => $_POST['fecha_pago'] ?? '',
            'usuario' => $this->__usuario,
        ]));
    }

    /**
     * Vista del reporte de pagos por corresponsal.
     */
    public function ReportePagosCorresponsal()
    {
        $hoy = date('Y-m-d');
        $hace30 = date('Y-m-d', strtotime('-29 days'));

        $js = <<<HTML
            <script>
                {$this->mensajes}
                {$this->configuraTabla}
                {$this->actualizaDatosTabla}
                {$this->consultaServidor}
                {$this->respuestaError}
                {$this->respuestaSuccess}
                {$this->descargaExcel}

                const idTabla = "reportePagosCorresponsal"

                const getParametros = (post = true) => {
                    const p = {
                        fechaInicial: $("#fechaInicial").val(),
                        fechaFinal: $("#fechaFinal").val()
                    }
                    if (post) return p
                    return Object.keys(p).map((key) => key + "=" + encodeURIComponent(p[key])).join("&")
                }

                const validaFechas = () => {
                    const fi = $("#fechaInicial").val()
                    const ff = $("#fechaFinal").val()
                    if (!fi || !ff) {
                        showError("Debe capturar la fecha inicial y la fecha final.")
                        return false
                    }
                    if (fi > ff) {
                        showError("La fecha inicial no puede ser mayor que la fecha final.")
                        return false
                    }
                    return true
                }

                const mapearFilas = (datos) => (datos || []).map((r) => [
                    r.CREDITO || "-",
                    r.CICLO || "-",
                    r.GRUPO || "-",
                    r.CDG_REGION || "-",
                    r.REGION || "-",
                    r.CDG_SUCURSAL || "-",
                    r.SUCURSAL || "-",
                    r.CORRESPONSAL || "-",
                    r.PAGOS ?? "-",
                    r.TOTAL_CICLO ?? "-"
                ])

                const ordenCorresponsal = ["OXXO", "PAYCASH", "BANCOPEL", "DESCONOCIDO"]
                const claseCorresponsal = {
                    OXXO: "rpc-badge-oxxo",
                    PAYCASH: "rpc-badge-paycash",
                    BANCOPEL: "rpc-badge-bancoppel",
                    DESCONOCIDO: "rpc-badge-desconocido"
                }

                const actualizarConteoCorresponsales = (datos) => {
                    // Cuenta registros (filas) por corresponsal = debe sumar el total de la tabla
                    const filas = {}
                    const pagos = {}
                    ;(datos || []).forEach((r) => {
                        const nombre = (r.CORRESPONSAL || "DESCONOCIDO").toString().trim().toUpperCase() || "DESCONOCIDO"
                        const nPagos = parseInt(r.PAGOS, 10)
                        filas[nombre] = (filas[nombre] || 0) + 1
                        pagos[nombre] = (pagos[nombre] || 0) + (isNaN(nPagos) ? 0 : nPagos)
                    })

                    const keys = Object.keys(filas).sort((a, b) => {
                        const ia = ordenCorresponsal.indexOf(a)
                        const ib = ordenCorresponsal.indexOf(b)
                        if (ia === -1 && ib === -1) return a.localeCompare(b)
                        if (ia === -1) return 1
                        if (ib === -1) return -1
                        return ia - ib
                    })

                    let totalFilas = 0
                    let totalPagos = 0
                    const html = keys.map((nombre) => {
                        totalFilas += filas[nombre]
                        totalPagos += (pagos[nombre] || 0)
                        const clase = claseCorresponsal[nombre] || "rpc-badge-desconocido"
                        return '<span class="ft-conteo ' + clase + '" title="' + (pagos[nombre] || 0).toLocaleString("es-MX") + ' pagos">'
                            + '<span>' + nombre + '</span><b>' + filas[nombre].toLocaleString("es-MX") + '</b>'
                            + '</span>'
                    }).join("")
                        + '<span class="ft-conteo rpc-badge-total" title="' + totalPagos.toLocaleString("es-MX") + ' pagos en total">'
                        + '<span>Total</span><b>' + totalFilas.toLocaleString("es-MX") + '</b></span>'
                    $("#conteoCorresponsales").html(html)
                }

                const mostrarResultados = (visible) => {
                    $("#reporteSinConsulta").toggle(!visible)
                    $("#reporteContenido").toggle(visible)
                    $("#reporteContenido").toggleClass("conDatos", visible)
                    if (!visible) $("#conteoCorresponsales").empty()
                }

                const buscarReporte = () => {
                    if (!validaFechas()) return
                    consultaServidor("/Pagos/BuscaReportePagosCorresponsal", getParametros(), (res) => {
                        if (!res.success) {
                            mostrarResultados(false)
                            return respuestaError(idTabla, res.mensaje)
                        }
                        if (!res.datos || res.datos.length === 0) {
                            mostrarResultados(false)
                            return respuestaError(idTabla, "No se encontraron registros para el rango de fechas solicitado.")
                        }
                        mostrarResultados(true)
                        actualizarConteoCorresponsales(res.datos)
                        respuestaSuccess(idTabla, mapearFilas(res.datos))
                    })
                }

                $(document).ready(() => {
                    configuraTabla(idTabla)
                    $("#buscar").click(buscarReporte)
                    $("#exportar").click(() => {
                        if (!validaFechas()) return
                        descargaExcel("/Pagos/ExportReportePagosCorresponsal/?" + getParametros(false))
                    })
                })
            </script>
        HTML;

        $extraHeader = $this->GetExtraHeader('Reporte pagos por corresponsal')
            . '<link href="/css/pagos-importar.css" rel="stylesheet">'
            . '<link href="/css/folios-tarjeta.css" rel="stylesheet">'
            . '<link href="/css/pagos-con-gl.css" rel="stylesheet">'
            . '<link href="/css/cierre-dia.css" rel="stylesheet">'
            . <<<'CSS'
            <style>
                #conteoCorresponsales {
                    display: flex;
                    flex-wrap: wrap;
                    align-items: center;
                    justify-content: flex-end;
                    gap: 8px;
                }
                #conteoCorresponsales .ft-conteo {
                    gap: 6px;
                    font-weight: 700;
                }
                #conteoCorresponsales .ft-conteo b {
                    font-variant-numeric: tabular-nums;
                }
                #conteoCorresponsales .rpc-badge-oxxo {
                    color: #b42318;
                    background: #fee4e2;
                    border-color: rgba(180, 35, 24, 0.28);
                }
                #conteoCorresponsales .rpc-badge-paycash {
                    color: #0f5a9a;
                    background: #e5f1fb;
                    border-color: rgba(15, 90, 154, 0.28);
                }
                #conteoCorresponsales .rpc-badge-bancoppel {
                    color: #5b21b6;
                    background: #efe7ff;
                    border-color: rgba(91, 33, 182, 0.28);
                }
                #conteoCorresponsales .rpc-badge-desconocido {
                    color: #b45309;
                    background: #fef3c7;
                    border-color: rgba(180, 83, 9, 0.28);
                }
                #conteoCorresponsales .rpc-badge-total {
                    color: #1f2937;
                    background: #eef2f7;
                    border-color: rgba(31, 41, 55, 0.2);
                }
                #reporteContenido,
                #reportePagosCorresponsal_wrapper {
                    overflow-x: hidden;
                    width: 100%;
                }
                #reportePagosCorresponsal {
                    width: 100% !important;
                    table-layout: fixed;
                    font-size: 12px;
                }
                #reportePagosCorresponsal th,
                #reportePagosCorresponsal td {
                    white-space: normal;
                    word-wrap: break-word;
                    overflow-wrap: break-word;
                    vertical-align: middle;
                }
                @media (prefers-color-scheme: dark) {
                    #conteoCorresponsales .rpc-badge-oxxo {
                        color: #ff7b72;
                        background: rgba(248, 81, 73, 0.16);
                        border-color: rgba(248, 81, 73, 0.3);
                    }
                    #conteoCorresponsales .rpc-badge-paycash {
                        color: #79c0ff;
                        background: rgba(88, 166, 255, 0.14);
                        border-color: rgba(88, 166, 255, 0.3);
                    }
                    #conteoCorresponsales .rpc-badge-bancoppel {
                        color: #d2a8ff;
                        background: rgba(163, 113, 247, 0.16);
                        border-color: rgba(163, 113, 247, 0.3);
                    }
                    #conteoCorresponsales .rpc-badge-desconocido {
                        color: #e3b341;
                        background: rgba(210, 153, 34, 0.16);
                        border-color: rgba(210, 153, 34, 0.3);
                    }
                    #conteoCorresponsales .rpc-badge-total {
                        color: #e6edf3;
                        background: rgba(255, 255, 255, 0.08);
                        border-color: rgba(255, 255, 255, 0.18);
                    }
                }
            </style>
            CSS;

        View::set('fechaInicial', $hace30);
        View::set('fechaFinal', $hoy);
        View::set('fechaMaxima', $hoy);
        View::set('header', $this->_contenedor->header($extraHeader));
        View::set('footer', $this->_contenedor->footer($js));
        View::render('pagos_reporte_corresponsal');
    }

    /**
     * Devuelve los datos del reporte de pagos por corresponsal en JSON.
     */
    public function BuscaReportePagosCorresponsal()
    {
        set_time_limit(600);
        $datos = [
            'fechaInicial' => isset($_POST['fechaInicial']) ? trim((string) $_POST['fechaInicial']) : null,
            'fechaFinal'   => isset($_POST['fechaFinal']) ? trim((string) $_POST['fechaFinal']) : null,
        ];

        if (!self::_validaFechaYMD($datos['fechaInicial']) || !self::_validaFechaYMD($datos['fechaFinal'])) {
            $this->Responde(false, 'Las fechas enviadas no son válidas (formato esperado AAAA-MM-DD).');
            return;
        }
        if ($datos['fechaInicial'] > $datos['fechaFinal']) {
            $this->Responde(false, 'La fecha inicial no puede ser mayor que la fecha final.');
            return;
        }

        echo json_encode(PagosDao::GetReportePagosCorresponsal($datos));
    }

    /**
     * Descarga en Excel del reporte de pagos por corresponsal.
     */
    public function ExportReportePagosCorresponsal()
    {
        set_time_limit(600);
        $datos = [
            'fechaInicial' => isset($_GET['fechaInicial']) ? trim((string) $_GET['fechaInicial']) : null,
            'fechaFinal'   => isset($_GET['fechaFinal']) ? trim((string) $_GET['fechaFinal']) : null,
        ];

        if (!self::_validaFechaYMD($datos['fechaInicial']) || !self::_validaFechaYMD($datos['fechaFinal']) || $datos['fechaInicial'] > $datos['fechaFinal']) {
            http_response_code(400);
            echo 'Rango de fechas inválido. Capture un rango correcto en formato AAAA-MM-DD.';
            return;
        }

        $estilos = \PHPSpreadsheet::GetEstilosExcel();
        $centrado = ['estilo' => $estilos['centrado']];

        $columnas = [
            \PHPSpreadsheet::ColumnaExcel('CREDITO', 'Crédito', $centrado),
            \PHPSpreadsheet::ColumnaExcel('CICLO', 'Ciclo', $centrado),
            \PHPSpreadsheet::ColumnaExcel('GRUPO', 'Grupo'),
            \PHPSpreadsheet::ColumnaExcel('CDG_REGION', 'Cód. Región', $centrado),
            \PHPSpreadsheet::ColumnaExcel('REGION', 'Región'),
            \PHPSpreadsheet::ColumnaExcel('CDG_SUCURSAL', 'Cód. Sucursal', $centrado),
            \PHPSpreadsheet::ColumnaExcel('SUCURSAL', 'Sucursal'),
            \PHPSpreadsheet::ColumnaExcel('CORRESPONSAL', 'Corresponsal', $centrado),
            \PHPSpreadsheet::ColumnaExcel('PAGOS', 'Pagos', $centrado),
            \PHPSpreadsheet::ColumnaExcel('TOTAL_CICLO', 'Total ciclo', $centrado),
        ];

        $resultado = PagosDao::GetReportePagosCorresponsal($datos);
        $filas = (!empty($resultado['success']) && isset($resultado['datos'])) ? $resultado['datos'] : [];

        \PHPSpreadsheet::DescargaExcel(
            'Reporte pagos por corresponsal CULTIVA',
            'Reporte pagos corresponsal',
            "Reporte pagos por corresponsal del {$datos['fechaInicial']} al {$datos['fechaFinal']}",
            $columnas,
            $filas
        );
    }

    /**
     * Valida que una cadena tenga el formato AAAA-MM-DD y sea una fecha real.
     */
    private static function _validaFechaYMD($fecha)
    {
        if (empty($fecha)) {
            return false;
        }
        $d = \DateTime::createFromFormat('Y-m-d', $fecha);
        return $d && $d->format('Y-m-d') === $fecha;
    }

    /**
     * @param callable $callback fn(string $ruta, string $nombre, string $corresponsal): array
     */
    private function procesarArchivo(callable $callback): void
    {
        if (empty($_FILES['archivo']['tmp_name']) || !is_uploaded_file($_FILES['archivo']['tmp_name'])) {
            echo json_encode(['success' => false, 'mensaje' => 'No se recibió el archivo.']);
            return;
        }

        $corresponsal = trim((string) ($_POST['corresponsal'] ?? ''));
        if ($corresponsal === '') {
            echo json_encode(['success' => false, 'mensaje' => 'Seleccione el corresponsal.']);
            return;
        }

        $nombre = basename((string) $_FILES['archivo']['name']);
        $ruta = $_FILES['archivo']['tmp_name'];

        echo json_encode($callback($ruta, $nombre, $corresponsal));
    }
}
