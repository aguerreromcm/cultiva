/**
 * Pestañas Histórico y Post cierre del Cierre de día (Cultiva).
 * Depende de jQuery, DataTables, consultaServidor, confirmarMovimiento, show*.
 */
(function (window, $) {
    "use strict";

    const ID_TABLA_APLICAR = "tablaAplicarPagos";
    const ID_TABLA_PDI = "tablaNoIdentificados";
    const ID_TABLA_RESULTADO = "tablaResultadoProceso";

    const estado = {
        fecha: "",
        panelPost: "",
        aplicar: null,
        noIdentificados: [],
        pdiActual: null,
        historico: [],
        gl: null
    };

    const TIPOS_MOVIMIENTO = {
        P: "Pago",
        X: "Pago electrónico",
        G: "Garantía"
    };

    const ESTADOS_HISTORICO = {
        finalizado: "cd-badge-ok",
        error: "cd-badge-danger",
        procesando: "cd-badge-warn",
        pendiente: "cd-badge-muted"
    };

    const DIAS_SEMANA = ["Domingo", "Lunes", "Martes", "Miércoles", "Jueves", "Viernes", "Sábado"];

    const escHtml = (s) => {
        const d = document.createElement("div");
        d.textContent = s == null ? "" : String(s);
        return d.innerHTML;
    };

    const moneda = (n) => {
        const v = Number(n) || 0;
        return v.toLocaleString("es-MX", { style: "currency", currency: "MXN" });
    };

    const entero = (n) => (Number(n) || 0).toLocaleString("es-MX", { maximumFractionDigits: 0 });

    const formateaFecha = (ymd) => {
        if (!ymd) return "—";
        const p = String(ymd).split("-");
        return p.length === 3 ? p[2] + "/" + p[1] + "/" + p[0] : ymd;
    };

    const diaSemana = (ymd) => {
        const p = String(ymd || "").split("-").map(Number);
        if (p.length !== 3) return "";
        return DIAS_SEMANA[new Date(p[0], p[1] - 1, p[2]).getDay()] || "";
    };

    const setBadge = (selector, texto, tipo) => {
        const el = $(selector);
        el.removeClass("pgl-badge-ok pgl-badge-warn pgl-badge-danger").text(texto || "");
        if (texto && tipo) el.addClass("pgl-badge-" + tipo);
    };

    const badge = (texto, clase) => '<span class="cd-badge ' + clase + '">' + escHtml(texto) + "</span>";

    const peticion = (url, datos, silencioso) => new Promise((resolve) => {
        if (!silencioso) return consultaServidor(url, datos, resolve);
        $.ajax({ url, type: "POST", data: datos, dataType: "json" })
            .done((r) => resolve(r || { success: false, mensaje: "" }))
            .fail(() => resolve({ success: false, mensaje: "" }));
    });

    const opcionesTabla = () => ({
        dom: "<'row'<'col-sm-6'l><'col-sm-6'f>><'cd-tabla-scroll'tr><'row'<'col-sm-5'i><'col-sm-7'p>>",
        pageLength: 10,
        lengthMenu: [[10, 25, 50, -1], [10, 25, 50, "Todos"]],
        order: [],
        autoWidth: false,
        language: {
            emptyTable: "No hay datos disponibles",
            paginate: { previous: "Anterior", next: "Siguiente" },
            info: "Mostrando de _START_ a _END_ de _TOTAL_ registros",
            infoEmpty: "Sin registros para mostrar",
            infoFiltered: "(filtrado de _MAX_ registros)",
            zeroRecords: "No se encontraron registros",
            lengthMenu: "Mostrar _MENU_ registros por página",
            search: "Buscar:"
        }
    });

    const llenaTabla = (id, filas) => {
        const tabla = $("#" + id).DataTable();
        tabla.clear();
        tabla.rows.add(filas);
        tabla.draw();
        tabla.columns.adjust();
    };

    const filasTabla = (id) => $($("#" + id).DataTable().rows().nodes());

    const ajustaTablas = () => {
        [ID_TABLA_APLICAR, ID_TABLA_PDI].forEach((id) => {
            if ($.fn.DataTable.isDataTable("#" + id)) $("#" + id).DataTable().columns.adjust();
        });
    };

    const actualizaEstadoConsulta = () => {
        const hayConsulta = !!estado.fecha;
        $(".cd-sin-consulta").toggle(!hayConsulta);
        $(".cd-contenido").toggle(hayConsulta);
    };

    const consultar = () => {
        const fecha = $("#fechaConsulta").val();
        if (!fecha) {
            $("#fechaConsulta").addClass("incorrecto").focus();
            return showWarning("Seleccione la fecha a consultar.");
        }
        $("#fechaConsulta").removeClass("incorrecto");
        estado.fecha = fecha;
        actualizaEstadoConsulta();
        cargarAplicar(false);
        cargarNoIdentificados(false);
        cargarHistorico(false);
    };

    const refrescarTrasProceso = (...secciones) => {
        if (!estado.fecha) return Promise.resolve();
        const cargadores = {
            historico: cargarHistorico,
            aplicar: cargarAplicar,
            noIdentificados: cargarNoIdentificados
        };
        return Promise.all(secciones.map((s) => (cargadores[s] ? cargadores[s](true) : Promise.resolve())));
    };

    window.refrescarHistoricoCierreDia = () => refrescarTrasProceso("historico");
    window.refrescarOperativosCierreDia = () => refrescarTrasProceso("aplicar", "noIdentificados");

    const mostrarResultado = (cfg) => {
        const conObservacion = (cfg.observaciones || 0) > 0;
        $("#lblResultadoTitulo").text(cfg.titulo);
        $("#lblResultadoFecha").text(formateaFecha(cfg.fecha));
        $("#thResultadoClave").text(cfg.columnaClave);
        $("#alertaResultadoProceso")
            .toggleClass("pgl-alerta-aviso", conObservacion)
            .toggleClass("ppc-alerta-ok", !conObservacion);
        $("#iconoResultadoProceso").attr("class", "fa " + (conObservacion ? "fa-exclamation-triangle" : "fa-check"));
        $("#txtResultadoProceso").text(cfg.mensaje || "");
        $("#badgeResImportacion").toggle(!!cfg.idImportacion);
        $("#lblResImportacion").text(cfg.idImportacion || "");
        $("#lblResProcesados").text(cfg.total || 0);
        $("#lblResCorrectos").text(cfg.correctos || 0);
        $("#lblResObservacion").text(cfg.observaciones || 0);
        llenaTabla(ID_TABLA_RESULTADO, cfg.filas || []);
        $("#modalResultadoProceso").modal("show");
    };

    const filaResultado = (d, clave) => [
        escHtml(d.CDGNS),
        escHtml(d.CICLO),
        escHtml(TIPOS_MOVIMIENTO[d.TIPO] || d.TIPO || ""),
        escHtml(clave),
        moneda(d.MONTO),
        '<span class="ft-conteo ppc-estado ' + (d.CORRECTO ? "pgl-badge-ok" : "pgl-badge-warn") + '">' + escHtml(d.ESTADO) + "</span>",
        escHtml(d.MENSAJE || "")
    ];

    const cargarHistorico = (silencioso) => peticion("/Pagos/ConsultaHistoricoCierre/", { fecha: estado.fecha }, silencioso).then((r) => {
        if (!r.success) {
            if (!silencioso && r.mensaje) showError(r.mensaje);
            return;
        }
        pintarHistorico((r.datos || {}).dias || []);
    });

    const pintarHistorico = (dias) => {
        estado.historico = dias;
        const valor = (v, formato) => (v === null || v === undefined ? "—" : formato(v));
        $("#tbodyHistorico").html(dias.map((d, i) => {
            let acciones = "—";
            if (d.estado !== "pendiente") {
                acciones = '<button type="button" class="btn btn-default btn-xs cd-ver-bitacora" data-indice="' + i + '" title="Ver bitácora del proceso">'
                    + '<i class="fa fa-list"></i> Bitácora</button>';
                if (d.estado !== "procesando") {
                    acciones += '<button type="button" class="btn btn-info btn-xs cd-ver-resumen" data-fecha="' + escHtml(d.fecha) + '" title="Resumen del cierre">'
                        + '<i class="fa fa-file-text-o"></i> Resumen</button>';
                }
            }
            return "<tr" + (d.consultada ? ' class="cd-fila-consultada"' : "") + ">"
                + "<td>" + escHtml(d.fechaFmt) + '<span class="cd-dia-semana">' + escHtml(diaSemana(d.fecha)) + "</span></td>"
                + "<td>" + badge(d.estadoTexto, ESTADOS_HISTORICO[d.estado] || "cd-badge-muted") + "</td>"
                + "<td>" + escHtml(d.usuario || "—") + "</td>"
                + "<td>" + escHtml(d.inicio || "—") + "</td>"
                + "<td>" + escHtml(d.fin || "—") + "</td>"
                + '<td class="cd-num">' + valor(d.registrosCierre, entero) + "</td>"
                + '<td class="cd-num">' + valor(d.creditosDevengo, entero) + "</td>"
                + '<td class="cd-num">' + valor(d.montoDevengo, moneda) + "</td>"
                + '<td class="cd-acciones-fila">' + acciones + "</td>"
                + "</tr>";
        }).join(""));
    };

    const abrirBitacora = (indice) => {
        const dia = estado.historico[indice];
        if (!dia) return;
        const lineas = String(dia.mensaje || "").split(/\r?\n/).filter((l) => l.trim() !== "");
        $("#lblBitacoraFecha").text("(" + dia.fechaFmt + " · " + dia.estadoTexto + ")");
        $("#listaBitacora").html(lineas.length
            ? lineas.map((l) => {
                const corte = l.indexOf(" - ");
                const hora = corte > 0 ? l.slice(0, corte) : "";
                const texto = corte > 0 ? l.slice(corte + 3) : l;
                return '<li><span class="cd-bitacora-hora">' + escHtml(hora) + "</span><span>" + escHtml(texto) + "</span></li>";
            }).join("")
            : "<li><span>El proceso no registró mensajes en la bitácora.</span></li>");
        $("#modalBitacora").modal("show");
    };

    const abrirResumenCierre = (fecha) => {
        $("#resumenCierreContenido").empty().hide();
        $("#modalInfoDiaCierreTitle").text("Resumen de cierre");
        $("#resumenCierreCargando").text("Cargando resumen…").show();
        $("#modalInfoDiaCierre").modal("show");
        peticion("/Pagos/InformacionDiaCierre/", { fecha }, true).then((r) => {
            if (!r.success || !r.datos) {
                $("#resumenCierreCargando").text(r.mensaje || "No fue posible cargar el resumen.");
                return;
            }
            $("#modalInfoDiaCierreTitle").text(r.datos.asunto || "Resumen de cierre");
            $("#resumenCierreCargando").hide();
            $("#resumenCierreContenido").html(r.datos.html).show();
        });
    };

    const seleccionarPanelPost = (panel) => {
        estado.panelPost = panel;
        $(".cd-post-opcion").each(function () {
            $(this).toggleClass("activa", $(this).data("panel") === panel);
        });
        $(".cd-post-panel").removeClass("activo");
        $("#panelPost-" + panel).addClass("activo");
        $("#postVacio").toggle(!panel);
        ajustaTablas();
    };

    const claveAplicar = (f) => f.CDGNS + "|" + f.CICLO + "|" + f.SECUENCIA;

    const cargarAplicar = (silencioso) => peticion("/Pagos/ConsultaPagosPostCierre/", { fecha: estado.fecha }, silencioso).then((r) => {
        if (!r.success) {
            if (!silencioso && r.mensaje) showError(r.mensaje);
            return;
        }
        pintarAplicar(r.datos || {}, r.mensaje);
    });

    const pintarAplicar = (datos, mensaje) => {
        estado.aplicar = datos;
        const resumen = datos.resumen || {};
        const cierre = datos.cierre || {};

        $("#lblAplFecha").text(formateaFecha(datos.fecha));
        $("#lblAplTotalPagos").text(entero(resumen.totalPagos));
        $("#lblAplTotalMonto").text(moneda(resumen.totalMonto));
        $("#lblAplPagos").text(entero(resumen.pagos));
        $("#lblAplMontoPagos").text(moneda(resumen.montoPagos));
        $("#lblAplElectronicos").text(entero(resumen.electronicos));
        $("#lblAplMontoElectronicos").text(moneda(resumen.montoElectronicos));

        if (cierre.enEjecucion) setBadge("#lblAplEstadoCierre", "Cierre en ejecución", "warn");
        else if (!cierre.ejecutado) setBadge("#lblAplEstadoCierre", "Sin cierre", "danger");
        else setBadge("#lblAplEstadoCierre", "Cierre generado", "ok");

        const sinPendientes = !(resumen.totalPagos > 0);
        $("#alertaAplBloqueo").toggle(!sinPendientes && !datos.puedeProcesar);
        $("#txtAplBloqueo").text(mensaje || "");
        $("#alertaAplSinPendientes").toggle(sinPendientes);

        const filas = (datos.filas || []).map((f) => [
            '<input type="checkbox" class="cd-sel-apl" value="' + escHtml(claveAplicar(f)) + '"'
                + (datos.puedeProcesar ? " checked" : " disabled") + ' title="Incluir en la aplicación">',
            escHtml(f.FECHA_FMT),
            escHtml(f.CDGNS),
            escHtml(f.CICLO),
            escHtml(f.NOMBRE || "—"),
            escHtml(f.REFERENCIA),
            escHtml(TIPOS_MOVIMIENTO[f.TIPO] || f.TIPO),
            moneda(f.MONTO)
        ]);
        llenaTabla(ID_TABLA_APLICAR, filas);
        $("#chkTodosAplicar").prop("disabled", !datos.puedeProcesar);
        actualizaSeleccionAplicar();
    };

    const actualizaSeleccionAplicar = () => {
        const filas = estado.aplicar ? (estado.aplicar.filas || []) : [];
        const claves = new Set(filasTabla(ID_TABLA_APLICAR).find("input.cd-sel-apl:checked").map(function () { return this.value; }).get());
        const elegidas = filas.filter((f) => claves.has(claveAplicar(f)));
        const monto = elegidas.reduce((s, f) => s + (Number(f.MONTO) || 0), 0);

        $("#chkTodosAplicar").prop("checked", filas.length > 0 && elegidas.length === filas.length);
        $("#lblAplSeleccion").text(filas.length ? elegidas.length + " de " + filas.length + " seleccionado(s) · " + moneda(monto) : "");
        $("#btnAplicarPagos").prop("disabled", !(estado.aplicar && estado.aplicar.puedeProcesar) || elegidas.length === 0);
        return { elegidas, monto };
    };

    const aplicarPagos = () => {
        if (typeof window.bloqueadoPorCierre === "function" && window.bloqueadoPorCierre()) return;
        if (!estado.aplicar) return showWarning("Consulte primero una fecha.");
        if (!estado.aplicar.puedeProcesar) return showWarning("Los pagos de esta fecha no se pueden aplicar en este momento.");
        const seleccion = actualizaSeleccionAplicar();
        if (!seleccion.elegidas.length) return showWarning("Seleccione al menos un pago para aplicar.");

        const fecha = estado.aplicar.fecha;
        const mensaje = "Se importarán y conciliarán " + seleccion.elegidas.length + " pago(s) por " + moneda(seleccion.monto)
            + " del " + formateaFecha(fecha) + ". Esta acción no se puede deshacer.";

        confirmarMovimiento("¿Aplicar pagos en cartera?", mensaje).then((continuar) => {
            if (!continuar) return;
            const claves = seleccion.elegidas.map(claveAplicar);
            consultaServidor("/Pagos/ProcesaPagosPostCierre/", { fecha, seleccion: 1, claves }, (r) => {
                if (!r.success) return showError(r.mensaje);
                const datos = r.datos || {};
                const resumen = datos.resumen || {};
                if (datos.consulta) pintarAplicar(datos.consulta, "");
                mostrarResultado({
                    titulo: "Resultado de la aplicación de pagos",
                    fecha,
                    columnaClave: "Referencia",
                    mensaje: r.mensaje,
                    idImportacion: datos.idImportacion,
                    total: resumen.totalPagos,
                    correctos: resumen.correctos,
                    observaciones: resumen.conObservacion,
                    filas: (datos.detalle || []).map((d) => filaResultado(d, d.REFERENCIA))
                });
            });
        });
    };

    const limpiarGL = () => {
        estado.gl = null;
        $("#glResultado").hide();
        $("#glVacio").show();
        $("#glRegistrar").prop("disabled", true);
        $("#glFechaAplicacion").val("").attr("min", "").attr("max", "");
    };

    const sugerirFechaGL = (minima, maxima, consulta) => (consulta && consulta >= minima && consulta <= maxima ? consulta : minima);

    const mostrarGL = (datos, mensaje) => {
        estado.gl = datos;
        $("#glVacio").hide();
        $("#lblGlCredito").text(datos.CDGNS || "—");
        $("#lblGlCiclo").text(datos.CICLO || "—");
        $("#lblGlSaldo").text(moneda(datos.SALDO));
        $("#lblGlGarantia").text(moneda(datos.GARANTIA));
        $("#lblGlFechaFin").text(datos.FECHA_FIN_FMT || "—");
        $("#lblGlReferencia").text(datos.REFERENCIA || "—");
        $("#glCardGarantia").toggleClass("es-liquida", !!datos.LIQUIDA);

        if (datos.RANGO_DISPONIBLE) {
            setBadge("#lblGlRango", formateaFecha(datos.FECHA_MINIMA) + " a " + formateaFecha(datos.FECHA_MAXIMA), "ok");
            $("#glFechaAplicacion")
                .attr("min", datos.FECHA_MINIMA)
                .attr("max", datos.FECHA_MAXIMA)
                .val(sugerirFechaGL(datos.FECHA_MINIMA, datos.FECHA_MAXIMA, datos.FECHA_CONSULTA));
            $("#alertaGlSinRango").hide();
            $("#glRegistrar").prop("disabled", (Number(datos.GARANTIA) || 0) <= 0);
        } else {
            setBadge("#lblGlRango", "Sin fechas disponibles", "warn");
            $("#glFechaAplicacion").val("").attr("min", "").attr("max", "");
            $("#txtGlSinRango").text(mensaje || "No hay rango de fechas disponible para aplicar la liquidación.");
            $("#alertaGlSinRango").show();
            $("#glRegistrar").prop("disabled", true);
        }

        $("#alertaGlLiquidacion").toggle(!!datos.LIQUIDA);
        setBadge("#lblGlEstado", datos.LIQUIDA ? "Liquidará el crédito" : "Ciclo 01 · Entregado", datos.LIQUIDA ? "danger" : "ok");
        $("#glResultado").show();
    };

    const consultarGL = () => {
        if (typeof window.bloqueadoPorCierre === "function" && window.bloqueadoPorCierre()) return;
        const credito = ($("#glCredito").val() || "").trim();
        if (!/^\d{1,6}$/.test(credito)) {
            $("#glCredito").addClass("incorrecto").focus();
            return showWarning(credito === "" ? "Debe ingresar un número de crédito." : "El número de crédito debe ser numérico (máximo 6 dígitos).");
        }
        $("#glCredito").removeClass("incorrecto");
        consultaServidor("/Pagos/ConsultaLiquidacionGL/", { credito }, (r) => {
            if (!r.success) {
                limpiarGL();
                return showError(r.mensaje);
            }
            mostrarGL(r.datos, r.mensaje);
        });
    };

    const registrarGL = () => {
        if (typeof window.bloqueadoPorCierre === "function" && window.bloqueadoPorCierre()) return;
        const gl = estado.gl;
        if (!gl) return showWarning("Consulte primero un crédito.");
        if (!gl.RANGO_DISPONIBLE) return showWarning("No hay fechas disponibles para aplicar la liquidación.");
        const fechaPago = $("#glFechaAplicacion").val();
        if (!fechaPago) return showWarning("Seleccione la fecha de aplicación.");
        if (fechaPago < gl.FECHA_MINIMA || fechaPago > gl.FECHA_MAXIMA) {
            return showWarning("La fecha debe estar entre " + formateaFecha(gl.FECHA_MINIMA) + " y " + formateaFecha(gl.FECHA_MAXIMA) + ".");
        }
        if ((Number(gl.GARANTIA) || 0) <= 0) return showWarning("El crédito no tiene saldo de garantía líquida para aplicar.");

        let titulo = "¿Aplicar liquidación con GL?";
        let mensaje = "Se aplicará la garantía de " + moneda(gl.GARANTIA) + " al crédito " + gl.CDGNS + " con fecha " + formateaFecha(fechaPago) + ".";
        if (gl.LIQUIDA) {
            titulo = "¡Atención! Este movimiento liquidará el crédito";
            mensaje = "La garantía (" + moneda(gl.GARANTIA) + ") es mayor o igual al saldo pendiente (" + moneda(gl.SALDO)
                + "). Al confirmar, el crédito " + gl.CDGNS + " quedará liquidado. ¿Desea continuar?";
        }

        confirmarMovimiento(titulo, mensaje).then((continuar) => {
            if (!continuar) return;
            consultaServidor("/Pagos/AplicaLiquidacionGL/", { credito: gl.CDGNS, fecha_pago: fechaPago }, (r) => {
                if (!r.success) return showError(r.mensaje);
                showSuccess(r.mensaje).then(() => {
                    const datos = r.datos || {};
                    if (datos.consulta) return mostrarGL(datos.consulta, datos.consulta_mensaje || "");
                    limpiarGL();
                    if (datos.liquida) showInfo("El crédito fue liquidado. Ya no aparece en situación Entregado / ciclo 01.");
                });
            });
        });
    };

    const cargarNoIdentificados = (silencioso) => peticion("/Pagos/ConsultaPagosNoIdentificados/", { fecha: estado.fecha }, silencioso).then((r) => {
        if (!r.success) {
            if (!silencioso && r.mensaje) showError(r.mensaje);
            return;
        }
        pintarNoIdentificados(r.datos || {});
    });

    const pintarNoIdentificados = (datos) => {
        estado.noIdentificados = datos.filas || [];
        const resumen = datos.resumen || {};
        $("#lblPdiFecha").text(formateaFecha(datos.fecha));
        setBadge(
            "#lblPdiResumen",
            resumen.total ? entero(resumen.total) + " pago(s) · " + moneda(resumen.monto) : "Sin pagos no identificados",
            resumen.total ? "warn" : "ok"
        );
        const filas = estado.noIdentificados.map((f, i) => [
            escHtml(f.FECHA_FMT),
            '<span class="celda-principal">' + escHtml(f.REFERENCIA || "—") + "</span>",
            escHtml(f.CDGCB),
            moneda(f.CANTIDAD),
            escHtml(f.DESCRIPCION || ""),
            escHtml(f.CDGPE_REG || "—") + (f.FECHA_REG ? '<span class="celda-secundaria">' + escHtml(f.FECHA_REG) + "</span>" : ""),
            '<button type="button" class="btn btn-warning btn-xs cd-aplicar-pdi" data-indice="' + i + '"><i class="fa fa-edit"></i> Aplicar</button>'
        ]);
        llenaTabla(ID_TABLA_PDI, filas);
    };

    const abrirAplicarPdi = (indice) => {
        if (typeof window.bloqueadoPorCierre === "function" && window.bloqueadoPorCierre()) return;
        const pago = estado.noIdentificados[indice];
        if (!pago) return;
        estado.pdiActual = pago;
        $("#pdiReferencia").text(pago.REFERENCIA || "—");
        $("#pdiMonto").text(moneda(pago.CANTIDAD));
        $("#pdiDescripcion").text(pago.DESCRIPCION || "—");
        $("#pdiTipo").val("P");
        $("#pdiCredito, #pdiCiclo").val("").removeClass("incorrecto");
        $("#modalAplicarPdi").modal("show");
    };

    const aplicarPdi = () => {
        if (typeof window.bloqueadoPorCierre === "function" && window.bloqueadoPorCierre()) return;
        const pago = estado.pdiActual;
        if (!pago) return;
        const tipo = $("#pdiTipo").val();
        const credito = ($("#pdiCredito").val() || "").trim();
        const ciclo = ($("#pdiCiclo").val() || "").trim();
        if (!/^\d{1,6}$/.test(credito)) {
            $("#pdiCredito").addClass("incorrecto").focus();
            return showWarning("Capture un número de crédito numérico (máximo 6 dígitos).");
        }
        if (!/^\d{1,2}$/.test(ciclo)) {
            $("#pdiCiclo").addClass("incorrecto").focus();
            return showWarning("Capture un ciclo numérico (máximo 2 dígitos).");
        }
        $("#pdiCredito, #pdiCiclo").removeClass("incorrecto");

        const creditoFmt = credito.padStart(6, "0");
        const cicloFmt = ciclo.padStart(2, "0");
        const mensaje = "El pago de " + moneda(pago.CANTIDAD) + " se identificará como " + (TIPOS_MOVIMIENTO[tipo] || tipo).toLowerCase()
            + " del crédito " + creditoFmt + " ciclo " + cicloFmt + " y se aplicará en cartera. ¿Desea continuar?";

        confirmarMovimiento("¿Aplicar pago no identificado?", mensaje).then((continuar) => {
            if (!continuar) return;
            consultaServidor("/Pagos/AplicaPagoNoIdentificado/", {
                fecha: pago.FECHA,
                secuencia: pago.SECUENCIA,
                credito: creditoFmt,
                ciclo: cicloFmt,
                tipo
            }, (r) => {
                if (!r.success) return showError(r.mensaje);
                $("#modalAplicarPdi").modal("hide");
                refrescarTrasProceso("noIdentificados");
                if (r.datos && r.datos.observacion) showWarning(r.mensaje);
                else showSuccess(r.mensaje);
            });
        });
    };

    $(function () {
        if (!$("#tabHistorico").length) return;

        $("#" + ID_TABLA_APLICAR).DataTable($.extend(true, {}, opcionesTabla(), {
            columnDefs: [
                { targets: 0, orderable: false, className: "cd-col-check" },
                { targets: 7, className: "cd-num" }
            ]
        }));
        $("#" + ID_TABLA_PDI).DataTable($.extend(true, {}, opcionesTabla(), {
            columnDefs: [
                { targets: 3, className: "cd-num" },
                { targets: 6, orderable: false }
            ]
        }));
        $("#" + ID_TABLA_RESULTADO).DataTable($.extend(true, {}, opcionesTabla(), {
            columnDefs: [{ targets: 4, className: "cd-num" }]
        }));

        actualizaEstadoConsulta();

        $("#btnConsultar").on("click", consultar);
        $("#fechaConsulta").on("keypress", (e) => {
            if (e.key === "Enter") consultar();
        });

        $('.ci-tabs a[data-toggle="tab"], .cd-tabs a[data-toggle="tab"]').on("shown.bs.tab", ajustaTablas);

        $("#tbodyHistorico")
            .on("click", ".cd-ver-bitacora", function () {
                abrirBitacora(Number($(this).data("indice")));
            })
            .on("click", ".cd-ver-resumen", function () {
                abrirResumenCierre(String($(this).data("fecha")));
            });

        $(".cd-post-opcion").on("click", function () {
            seleccionarPanelPost($(this).data("panel"));
        });

        $("#btnAplicarPagos").on("click", aplicarPagos);
        $("#" + ID_TABLA_APLICAR).on("change", "input.cd-sel-apl", actualizaSeleccionAplicar);
        $("#chkTodosAplicar").on("click", (e) => e.stopPropagation()).on("change", function () {
            filasTabla(ID_TABLA_APLICAR).find("input.cd-sel-apl").not(":disabled").prop("checked", this.checked);
            actualizaSeleccionAplicar();
        });

        $("#glBuscar").on("click", consultarGL);
        $("#glCredito").on("keypress", (e) => {
            if (e.key === "Enter") consultarGL();
        });
        $("#glRegistrar").on("click", registrarGL);

        $("#" + ID_TABLA_PDI).on("click", ".cd-aplicar-pdi", function () {
            abrirAplicarPdi(Number($(this).data("indice")));
        });
        $("#btnAplicarPdi").on("click", aplicarPdi);

        $("#modalResultadoProceso").on("shown.bs.modal", () => {
            $("#" + ID_TABLA_RESULTADO).DataTable().columns.adjust();
        });
    });
})(window, jQuery);
