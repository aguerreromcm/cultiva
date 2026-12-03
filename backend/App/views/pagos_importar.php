<?= $header; ?>

<div class="right_col">
    <div class="panel panel-default pagos-import-page cierre-dia-page pagos-post-cierre-page pagos-gl-page folios-tarjeta-page">
        <div class="panel-body">
            <div class="x_title">
                <h3>Cierre de día</h3>
                <div class="clearfix"></div>
            </div>

            <p class="text-muted ci-descripcion">
                Importe pagos de <strong>OXXO</strong>, <strong>PAYCASH</strong> o <strong>BanCoppel</strong> y ejecute el cierre del día. Use las pestañas <strong>Histórico</strong> y <strong>Post cierre</strong> para consultar cierres previos, aplicar pagos, liquidar garantías o identificar pagos.
            </p>

            <div class="ci-toolbar-row cd-toolbar-row">
                <div class="panel-card ft-toolbar ci-toolbar">
                    <div class="ft-toolbar-inner">
                        <div class="ci-field ci-field-fecha-cierre">
                            <label class="ft-tb-lbl" for="fechaConsulta">
                                <i class="fa fa-search"></i> Fecha a consultar
                            </label>
                            <input type="date" id="fechaConsulta" class="form-control ci-control"
                                max="<?= date('Y-m-d') ?>"
                                value="<?= date('Y-m-d', strtotime('-1 day')) ?>">
                        </div>
                        <div class="ci-field ci-field-acciones">
                            <span class="ft-tb-lbl ci-lbl-spacer" aria-hidden="true">&nbsp;</span>
                            <div class="ci-acciones-line">
                                <button type="button" id="btnConsultar" class="btn btn-primary">
                                    <i class="fa fa-search"></i> Consultar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="panel-card ft-toolbar ci-toolbar ci-toolbar-cierre">
                    <div class="ft-toolbar-inner">
                        <div class="ci-field ci-field-fecha-cierre">
                            <label class="ft-tb-lbl" for="fecha_cierre">
                                <i class="fa fa-calendar"></i> Fecha de cierre
                            </label>
                            <input type="date" id="fecha_cierre" class="form-control ci-control">
                        </div>
                        <div class="ci-field ci-field-acciones">
                            <span class="ft-tb-lbl ci-lbl-spacer" aria-hidden="true">&nbsp;</span>
                            <div class="ci-acciones-line">
                                <button type="button" id="btn_procesar_cierre" class="btn btn-success">
                                    <i class="fa fa-cogs"></i> Procesar cierre
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="alert alert-warning" role="alert" style="display: none;" id="alertaEjecucion">
                <strong>El cierre se está ejecutando.</strong><br>
                <span id="tiempoEstimado"></span>
            </div>

            <div class="panel-card ci-tabs-wrap">
                <div class="head" style="padding-bottom: 0;">
                    <ul class="nav nav-tabs ci-tabs" role="tablist">
                        <li role="presentation" class="active">
                            <a href="#tab-historial" aria-controls="tab-historial" role="tab" data-toggle="tab">
                                <i class="fa fa-money"></i> Pagos
                            </a>
                        </li>
                        <li role="presentation">
                            <a href="#tab-incidencias" aria-controls="tab-incidencias" role="tab" data-toggle="tab">
                                <i class="fa fa-exclamation-triangle"></i> Incidencias
                            </a>
                        </li>
                        <li role="presentation">
                            <a href="#tabHistorico" aria-controls="tabHistorico" role="tab" data-toggle="tab">
                                <i class="fa fa-history"></i> Histórico
                            </a>
                        </li>
                        <li role="presentation">
                            <a href="#tabPostcierre" aria-controls="tabPostcierre" role="tab" data-toggle="tab">
                                <i class="fa fa-check-square-o"></i> Post cierre
                            </a>
                        </li>
                    </ul>
                </div>
                <div class="body tab-content">
                    <div role="tabpanel" class="tab-pane active" id="tab-historial">
                        <div class="panel-card ft-toolbar ci-toolbar" style="margin-bottom: 16px;">
                            <div class="ft-toolbar-inner">
                                <div class="ci-field ci-field-corresponsal">
                                    <label class="ft-tb-lbl" for="corresponsal">
                                        <i class="fa fa-building-o"></i> Corresponsal
                                    </label>
                                    <select id="corresponsal" class="form-control ci-control">
                                        <option value="">— Seleccione —</option>
                                        <option value="OXXO">OXXO (.dat)</option>
                                        <option value="PAYCASH">PAYCASH (.csv)</option>
                                        <option value="BANCOPPEL">BanCoppel (.xls)</option>
                                    </select>
                                </div>
                                <div class="ft-toolbar-sep" aria-hidden="true"></div>
                                <div class="ci-field ci-field-archivo">
                                    <label class="ft-tb-lbl" for="archivo_layout">
                                        <i class="fa fa-file-text-o"></i> Archivo de layout
                                    </label>
                                    <input type="file" id="archivo_layout" class="form-control ci-control">
                                    <small id="hint-extension" class="ci-hint"></small>
                                </div>
                                <div class="ft-toolbar-sep" aria-hidden="true"></div>
                                <div class="ci-field ci-field-acciones">
                                    <span class="ft-tb-lbl ci-lbl-spacer" aria-hidden="true">&nbsp;</span>
                                    <div class="ci-acciones-line">
                                        <button type="button" id="btn_previsualizar" class="btn btn-primary">
                                            <i class="fa fa-eye"></i> Previsualizar
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="ci-tab-intro-row">
                            <p class="ci-tab-intro">
                                Archivos importados en los últimos 15 días. Un archivo ya importado no podrá cargarse de nuevo.
                                Puede eliminarlo solo si ninguno de sus pagos ha sido procesado en el cierre.
                            </p>
                            <button type="button" id="btn_exportar_pagos" class="btn btn-success btn-sm" disabled>
                                <i class="fa fa-file-excel-o"></i> Exportar pagos seleccionados <span id="exp_contador"></span>
                            </button>
                        </div>
                        <table class="table table-striped table-bordered table-hover" id="tabla-historial-importacion">
                            <thead>
                                <tr>
                                    <th class="ci-col-check"><input type="checkbox" id="exp_todos" title="Seleccionar todos"></th>
                                    <th>Archivo</th>
                                    <th>Fecha pago</th>
                                    <th>Registros</th>
                                    <th>Monto</th>
                                    <th>Incidencias</th>
                                    <th>Fecha de importación</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>

                    <div role="tabpanel" class="tab-pane" id="tab-incidencias">
                        <p class="ci-tab-intro">
                            Pagos con crédito <strong>000000</strong> y ciclo <strong>00</strong> por referencia inválida o crédito no encontrado.
                            Seleccione si es pago, garantía o seguro y capture el crédito y ciclo correctos de un préstamo en situación <strong>Entregado</strong>.
                            Las incidencias ya procesadas en el cierre no se pueden corregir.
                        </p>
                        <table class="table table-striped table-bordered table-hover" id="tabla-incidencias-importacion">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Referencia</th>
                                    <th>Crédito</th>
                                    <th>Ciclo</th>
                                    <th>Monto</th>
                                    <th>Archivo</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>

                    <div role="tabpanel" class="tab-pane" id="tabHistorico">
                        <div class="ft-vacio pgl-vacio cd-sin-consulta">
                            <div class="pgl-vacio-icon"><i class="fa fa-history"></i></div>
                            <h4>Sin consulta activa</h4>
                            <p>Seleccione la fecha a consultar y presione Consultar.</p>
                        </div>
                        <div class="cd-contenido" style="display: none;">
                            <p class="ci-tab-intro cd-tab-intro">Cierre del día consultado y de los 6 días anteriores, según la bitácora de cierre.</p>
                            <div class="table-responsive">
                                <table class="table table-striped table-bordered table-hover" id="tablaHistorico">
                                    <thead>
                                        <tr>
                                            <th>Fecha de cierre</th>
                                            <th>Estado</th>
                                            <th>Usuario</th>
                                            <th>Inicio</th>
                                            <th>Fin</th>
                                            <th class="cd-num">Registros de cierre</th>
                                            <th class="cd-num">Créditos devengo</th>
                                            <th class="cd-num">Monto devengado</th>
                                            <th>Detalle</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbodyHistorico"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div role="tabpanel" class="tab-pane" id="tabPostcierre">
                        <div class="cd-post-opciones">
                            <button type="button" class="cd-post-opcion" data-panel="aplicar">
                                <span class="cd-post-icono"><i class="fa fa-exchange"></i></span>
                                <span class="cd-post-texto">
                                    <strong>Aplicar pagos</strong>
                                    <span>Pagos (P) y pagos electrónicos (X) del día que aún no se aplican. Se procesan solo en cartera, sin regenerar el cierre.</span>
                                </span>
                            </button>
                            <button type="button" class="cd-post-opcion" data-panel="garantias">
                                <span class="cd-post-icono"><i class="fa fa-shield"></i></span>
                                <span class="cd-post-texto">
                                    <strong>Liquidación de garantías</strong>
                                    <span>Aplica el saldo de garantía líquida a un crédito para liquidarlo.</span>
                                </span>
                            </button>
                            <button type="button" class="cd-post-opcion" data-panel="noIdentificados">
                                <span class="cd-post-icono"><i class="fa fa-question-circle"></i></span>
                                <span class="cd-post-texto">
                                    <strong>Pagos no identificados</strong>
                                    <span>Asigna crédito, ciclo y tipo de movimiento a los pagos no identificados del día y los aplica en cartera.</span>
                                </span>
                            </button>
                        </div>

                        <div class="ft-vacio pgl-vacio" id="postVacio">
                            <div class="pgl-vacio-icon"><i class="fa fa-hand-pointer-o"></i></div>
                            <h4>Seleccione una opción</h4>
                            <p>Elija la acción posterior al cierre que desea realizar.</p>
                        </div>

                        <div class="cd-post-panel" id="panelPost-aplicar">
                            <div class="ft-vacio pgl-vacio cd-sin-consulta">
                                <div class="pgl-vacio-icon"><i class="fa fa-exchange"></i></div>
                                <h4>Sin consulta activa</h4>
                                <p>Seleccione la fecha a consultar y presione Consultar.</p>
                            </div>
                            <div class="cd-contenido" style="display: none;">
                                <div class="cd-post-head">
                                    <h4><i class="fa fa-exchange"></i> Pagos pendientes de aplicar del <span id="lblAplFecha">—</span></h4>
                                    <span class="ft-conteo" id="lblAplEstadoCierre"></span>
                                </div>
                                <div id="alertaAplBloqueo" class="pgl-alerta pgl-alerta-aviso" style="display: none;">
                                    <span class="pgl-alerta-icon"><i class="fa fa-lock"></i></span>
                                    <div>
                                        <strong>No es posible aplicar los pagos</strong>
                                        <p id="txtAplBloqueo"></p>
                                    </div>
                                </div>
                                <div id="alertaAplSinPendientes" class="pgl-alerta ppc-alerta-ok" style="display: none;">
                                    <span class="pgl-alerta-icon"><i class="fa fa-check"></i></span>
                                    <div>
                                        <strong>Sin pagos pendientes</strong>
                                        <p>Todos los pagos de esta fecha ya fueron aplicados.</p>
                                    </div>
                                </div>
                                <div class="pgl-operacion">
                                    <div class="pgl-money-card pgl-money-garantia">
                                        <div class="pgl-money-top">
                                            <span class="pgl-money-label">Total pendiente</span>
                                            <i class="fa fa-list"></i>
                                        </div>
                                        <div class="pgl-money-value" id="lblAplTotalMonto">—</div>
                                        <p class="pgl-money-note"><span id="lblAplTotalPagos">0</span> registro(s)</p>
                                    </div>
                                    <div class="pgl-money-card pgl-money-saldo">
                                        <div class="pgl-money-top">
                                            <span class="pgl-money-label">Pagos / Pagos electrónicos</span>
                                            <i class="fa fa-money"></i>
                                        </div>
                                        <div class="ppc-desglose">
                                            <span><b id="lblAplPagos">0</b> pagos · <span id="lblAplMontoPagos">$0.00</span></span>
                                            <span><b id="lblAplElectronicos">0</b> electrónicos · <span id="lblAplMontoElectronicos">$0.00</span></span>
                                        </div>
                                    </div>
                                    <div class="pgl-accion">
                                        <p class="pgl-money-note ppc-accion-nota">Importa y concilia los pagos seleccionados igual que el cierre de día, sin regenerar el cierre de cartera ni el devengo.</p>
                                        <button type="button" class="btn btn-success pgl-btn-aplicar" id="btnAplicarPagos" disabled>
                                            <i class="fa fa-check"></i>
                                            <span>Aplicar en cartera</span>
                                        </button>
                                        <p class="pgl-money-note ppc-seleccion" id="lblAplSeleccion"></p>
                                    </div>
                                </div>
                                <div class="ppc-tabla">
                                    <table class="table table-striped table-bordered table-hover" id="tablaAplicarPagos" style="width: 100%;">
                                        <thead>
                                            <tr>
                                                <th><input type="checkbox" id="chkTodosAplicar" title="Seleccionar todos"></th>
                                                <th>Fecha</th>
                                                <th>Crédito</th>
                                                <th>Ciclo</th>
                                                <th>Nombre</th>
                                                <th>Referencia</th>
                                                <th>Tipo</th>
                                                <th>Monto</th>
                                            </tr>
                                        </thead>
                                        <tbody></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="cd-post-panel" id="panelPost-garantias">
                            <div class="cd-gl-buscar">
                                <div class="ft-search">
                                    <label class="ft-tb-lbl" for="glCredito">
                                        <i class="fa fa-search"></i> Número de crédito
                                    </label>
                                    <div class="ft-search-line">
                                        <input class="form-control" type="text" id="glCredito" placeholder="Ej. 019692" maxlength="6" autocomplete="off">
                                        <button type="button" class="btn btn-primary" id="glBuscar">
                                            <i class="fa fa-search"></i> Buscar
                                        </button>
                                    </div>
                                </div>
                                <p class="ci-tab-intro cd-tab-intro">Ingrese el crédito para consultar su saldo pendiente y la garantía líquida que se aplicará para liquidarlo.</p>
                            </div>
                            <div id="glVacio" class="ft-vacio pgl-vacio">
                                <div class="pgl-vacio-icon"><i class="fa fa-shield"></i></div>
                                <h4>Sin crédito consultado</h4>
                            </div>
                            <div id="glResultado" style="display: none;">
                                <div class="pgl-head-badges cd-gl-badges">
                                    <span class="ft-conteo" id="lblGlEstado"></span>
                                    <span class="ft-conteo" id="lblGlRango"></span>
                                </div>
                                <div id="alertaGlLiquidacion" class="pgl-alerta pgl-alerta-peligro" style="display: none;">
                                    <span class="pgl-alerta-icon"><i class="fa fa-exclamation-triangle"></i></span>
                                    <div>
                                        <strong>Este movimiento liquidará el crédito</strong>
                                        <p>La garantía es mayor o igual al saldo pendiente. Al confirmar, el crédito quedará liquidado.</p>
                                    </div>
                                </div>
                                <div id="alertaGlSinRango" class="pgl-alerta pgl-alerta-aviso" style="display: none;">
                                    <span class="pgl-alerta-icon"><i class="fa fa-calendar-times-o"></i></span>
                                    <div>
                                        <strong>Sin rango de fechas disponible</strong>
                                        <p id="txtGlSinRango"></p>
                                    </div>
                                </div>
                                <div class="pgl-identidad">
                                    <div class="pgl-id-item pgl-id-credito">
                                        <span class="pgl-id-icon"><i class="fa fa-hashtag"></i></span>
                                        <div class="pgl-id-copy">
                                            <label>Crédito</label>
                                            <span id="lblGlCredito">—</span>
                                        </div>
                                    </div>
                                    <div class="pgl-id-item">
                                        <span class="pgl-id-icon"><i class="fa fa-refresh"></i></span>
                                        <div class="pgl-id-copy">
                                            <label>Ciclo</label>
                                            <span id="lblGlCiclo">—</span>
                                        </div>
                                    </div>
                                    <div class="pgl-id-item">
                                        <span class="pgl-id-icon"><i class="fa fa-calendar"></i></span>
                                        <div class="pgl-id-copy">
                                            <label>Fecha fin</label>
                                            <span id="lblGlFechaFin">—</span>
                                        </div>
                                    </div>
                                    <div class="pgl-id-item pgl-id-ref">
                                        <span class="pgl-id-icon"><i class="fa fa-barcode"></i></span>
                                        <div class="pgl-id-copy">
                                            <label>Referencia</label>
                                            <span id="lblGlReferencia">—</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="pgl-operacion">
                                    <div class="pgl-money-card pgl-money-saldo">
                                        <div class="pgl-money-top">
                                            <span class="pgl-money-label">Saldo pendiente</span>
                                            <i class="fa fa-line-chart"></i>
                                        </div>
                                        <div class="pgl-money-value" id="lblGlSaldo">—</div>
                                        <p class="pgl-money-note">Monto por cobrar del crédito</p>
                                    </div>
                                    <div class="pgl-money-card pgl-money-garantia" id="glCardGarantia">
                                        <div class="pgl-money-top">
                                            <span class="pgl-money-label">Garantía líquida (GL)</span>
                                            <i class="fa fa-shield"></i>
                                        </div>
                                        <div class="pgl-money-value" id="lblGlGarantia">—</div>
                                        <p class="pgl-money-note">Monto que se aplicará al registrar</p>
                                    </div>
                                    <div class="pgl-accion">
                                        <div class="pgl-registro-fecha">
                                            <label class="ft-tb-lbl" for="glFechaAplicacion">
                                                <i class="fa fa-calendar"></i> Fecha de aplicación
                                            </label>
                                            <div class="pgl-accion-controls">
                                                <input type="date" class="form-control" id="glFechaAplicacion">
                                                <button type="button" class="btn btn-success pgl-btn-aplicar" id="glRegistrar" disabled>
                                                    <i class="fa fa-check"></i>
                                                    <span>Aplicar liquidación</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="cd-post-panel" id="panelPost-noIdentificados">
                            <div class="ft-vacio pgl-vacio cd-sin-consulta">
                                <div class="pgl-vacio-icon"><i class="fa fa-question-circle"></i></div>
                                <h4>Sin consulta activa</h4>
                                <p>Seleccione la fecha a consultar y presione Consultar.</p>
                            </div>
                            <div class="cd-contenido" style="display: none;">
                                <div class="cd-post-head">
                                    <h4><i class="fa fa-question-circle"></i> Pagos no identificados del <span id="lblPdiFecha">—</span></h4>
                                    <span class="ft-conteo" id="lblPdiResumen"></span>
                                </div>
                                <p class="ci-tab-intro cd-tab-intro">
                                    Capture el crédito, ciclo y tipo de movimiento de cada pago. El crédito debe estar en situación Entregado;
                                    el pago se identifica y se aplica en cartera.
                                </p>
                                <table class="table table-striped table-bordered table-hover" id="tablaNoIdentificados" style="width: 100%;">
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th>Referencia</th>
                                            <th>Cuenta</th>
                                            <th>Monto</th>
                                            <th>Descripción</th>
                                            <th>Registró</th>
                                            <th>Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="modalResultadoProceso" tabindex="-1" role="dialog" aria-labelledby="modalResultadoProcesoTitle">
                <div class="modal-dialog modal-lg ppc-modal-dialog" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title ppc-modal-title" id="modalResultadoProcesoTitle">
                                <i class="fa fa-check-square-o"></i> <span id="lblResultadoTitulo">Resultado del proceso</span>
                                <span class="ppc-modal-fecha"><i class="fa fa-calendar"></i> Registros del <span id="lblResultadoFecha">—</span></span>
                            </h4>
                        </div>
                        <div class="modal-body">
                            <div id="alertaResultadoProceso" class="pgl-alerta ppc-alerta-ok">
                                <span class="pgl-alerta-icon"><i id="iconoResultadoProceso" class="fa fa-check"></i></span>
                                <div>
                                    <strong id="txtResultadoProceso"></strong>
                                    <div class="pgl-head-badges ppc-modal-badges">
                                        <span class="ft-conteo" id="badgeResImportacion">Importación <b id="lblResImportacion">—</b></span>
                                        <span class="ft-conteo">Procesados <b id="lblResProcesados">0</b></span>
                                        <span class="ft-conteo pgl-badge-ok">Correctos <b id="lblResCorrectos">0</b></span>
                                        <span class="ft-conteo pgl-badge-warn">Con observaciones <b id="lblResObservacion">0</b></span>
                                    </div>
                                </div>
                            </div>
                            <table class="table table-striped table-bordered table-hover" id="tablaResultadoProceso" style="width: 100%;">
                                <thead>
                                    <tr>
                                        <th>Crédito</th>
                                        <th>Ciclo</th>
                                        <th>Tipo</th>
                                        <th id="thResultadoClave">Referencia</th>
                                        <th>Monto</th>
                                        <th>Estado</th>
                                        <th>Observaciones</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="modalAplicarPdi" tabindex="-1" role="dialog" aria-labelledby="modalAplicarPdiTitle">
                <div class="modal-dialog" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="modalAplicarPdiTitle">Aplicar pago no identificado</h4>
                        </div>
                        <div class="modal-body">
                            <div class="cd-modal-info">
                                <strong>Referencia:</strong> <span id="pdiReferencia"></span><br>
                                <strong>Monto:</strong> <span id="pdiMonto"></span><br>
                                <strong>Motivo:</strong> <span id="pdiDescripcion"></span>
                            </div>
                            <div class="form-group">
                                <label for="pdiTipo">Tipo de movimiento *</label>
                                <select id="pdiTipo" class="form-control">
                                    <option value="P" selected>P - Pago</option>
                                    <option value="X">X - Pago electrónico</option>
                                    <option value="G">G - Garantía</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="pdiCredito">Número de crédito *</label>
                                <input type="text" id="pdiCredito" class="form-control" maxlength="6" placeholder="000000" autocomplete="off">
                            </div>
                            <div class="form-group">
                                <label for="pdiCiclo">Ciclo *</label>
                                <input type="text" id="pdiCiclo" class="form-control" maxlength="2" placeholder="00" autocomplete="off">
                            </div>
                            <p class="text-muted small" style="margin-bottom: 0;">
                                Se validará que el crédito y ciclo existan y estén en situación Entregado.
                            </p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                            <button type="button" id="btnAplicarPdi" class="btn btn-primary">
                                <i class="fa fa-check"></i> Aplicar pago
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalPreviewImportacion" tabindex="-1" role="dialog" aria-labelledby="modalPreviewImportacionTitle">
    <div class="modal-dialog modal-lg ci-modal-preview" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span>&times;</span></button>
                <h4 class="modal-title" id="modalPreviewImportacionTitle">Vista previa del archivo</h4>
            </div>
            <div class="modal-body">
                <p class="ci-tab-intro" style="margin-top: 0;">
                    <span id="resumen-preview" class="text-muted"></span>
                </p>
                <div id="desglose-preview-fechas" class="ci-desglose-fechas" style="display: none;"></div>
                <table class="table table-striped table-bordered table-hover" id="tabla-preview-importacion">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Referencia</th>
                            <th>Crédito</th>
                            <th>Ciclo</th>
                            <th>Monto</th>
                            <th>Estatus</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                <button type="button" id="btn_confirmar" class="btn btn-success" disabled>
                    <i class="fa fa-upload"></i> Confirmar
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalDetalleImportacion" tabindex="-1" role="dialog" aria-labelledby="modalDetalleImportacionTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span>&times;</span></button>
                <h4 class="modal-title" id="modalDetalleImportacionTitle">Registros importados</h4>
            </div>
            <div class="modal-body">
                <p class="ci-tab-intro" style="margin-top: 0;">
                    Archivo: <strong id="detalle_archivo_nombre"></strong>
                    <span id="detalle_resumen" class="text-muted"></span>
                </p>
                <table class="table table-striped table-bordered table-hover" id="tabla-detalle-importacion">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Referencia</th>
                            <th>Crédito</th>
                            <th>Ciclo</th>
                            <th>Monto</th>
                            <th>Estatus</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCorregirIncidencia" tabindex="-1" role="dialog" aria-labelledby="modalCorregirIncidenciaTitle">
    <div class="modal-dialog ci-corr-dialog" role="document">
        <div class="modal-content ci-corr-modal">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span>&times;</span></button>
                <h4 class="modal-title" id="modalCorregirIncidenciaTitle">
                    <i class="fa fa-wrench"></i> Corregir incidencia
                </h4>
            </div>
            <div class="modal-body">
                <input type="hidden" id="corr_fecha">
                <input type="hidden" id="corr_secuencia">

                <div class="ci-corr-resumen">
                    <div class="ci-corr-resumen-item">
                        <span class="ci-corr-resumen-label">Referencia original</span>
                        <strong id="corr_referencia" class="ci-corr-resumen-valor">—</strong>
                    </div>
                    <div class="ci-corr-resumen-item">
                        <span class="ci-corr-resumen-label">Monto</span>
                        <strong id="corr_monto" class="ci-corr-resumen-valor">—</strong>
                    </div>
                </div>

                <div class="ci-corr-seccion">
                    <h5 class="ci-corr-seccion-titulo">Datos de corrección</h5>
                    <div class="form-group">
                        <label for="corr_tipo">Tipo de registro *</label>
                        <select id="corr_tipo" class="form-control">
                            <option value="P" selected>Pago</option>
                            <option value="0">Garantía</option>
                        </select>
                    </div>
                    <div class="ci-corr-grid">
                        <div class="form-group">
                            <label for="corr_credito">Número de crédito *</label>
                            <input type="text" id="corr_credito" class="form-control" maxlength="6" placeholder="000000" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label for="corr_ciclo">Ciclo *</label>
                            <input type="text" id="corr_ciclo" class="form-control" maxlength="3" placeholder="00" autocomplete="off">
                        </div>
                    </div>
                    <div class="ci-corr-grupo-box" id="corr_grupo_info" style="display: none;">
                        <span class="ci-corr-grupo-label"><i class="fa fa-users"></i> Grupo</span>
                        <strong id="corr_grupo_nombre">—</strong>
                    </div>
                </div>

                <div class="ci-corr-seccion ci-corr-buscar-wrap">
                    <h5 class="ci-corr-seccion-titulo">Buscar por nombre de grupo</h5>
                    <div class="ci-corr-buscar">
                        <input type="text" id="corr_buscar_grupo" class="form-control" maxlength="60" placeholder="Ej. CIRCONIA" autocomplete="off">
                        <button type="button" id="btn_buscar_grupo" class="btn btn-primary">
                            <i class="fa fa-search"></i> Buscar
                        </button>
                    </div>
                    <div id="corr_grupos_resultados" class="ci-corr-resultados" style="display: none;">
                        <p class="ci-corr-resultados-resumen" id="corr_grupos_resumen"></p>
                        <div class="ci-corr-tabla-wrap">
                            <table class="table table-striped table-bordered table-hover" id="tablaGruposIncidencia">
                                <thead>
                                    <tr>
                                        <th>Crédito</th>
                                        <th>Ciclo</th>
                                        <th>Sucursal</th>
                                        <th>Acción</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="ci-corr-nota">
                    <i class="fa fa-info-circle"></i>
                    <span>
                        Se validará que el crédito y ciclo correspondan a un préstamo en situación Entregado.
                        La referencia se generará con la clave del tipo (P: pago, G: garantía, 0: seguro),
                        el crédito, el tipo de producto y el dígito verificador.
                    </span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                <button type="button" id="btn_guardar_correccion" class="btn btn-primary">
                    <i class="fa fa-save"></i> Guardar corrección
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalBitacora" tabindex="-1" role="dialog" aria-labelledby="modalBitacoraTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="modalBitacoraTitle">Bitácora del cierre <small id="lblBitacoraFecha" class="text-muted"></small></h4>
            </div>
            <div class="modal-body">
                <ul class="cd-bitacora" id="listaBitacora"></ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalInfoDiaCierre" tabindex="-1" role="dialog" aria-labelledby="modalInfoDiaCierreTitle">
    <div class="modal-dialog cd-modal-correo" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="modalInfoDiaCierreTitle">Resumen de cierre</h4>
            </div>
            <div class="modal-body">
                <p id="resumenCierreCargando" class="text-muted text-center" style="margin: 24px 0;">Cargando resumen…</p>
                <div id="resumenCierreContenido" class="cd-correo-resumen" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<?= $footer; ?>
