<?= $header; ?>

<div class="right_col">
    <div class="panel panel-default pagos-import-page cierre-dia-page pagos-gl-page">
        <div class="panel-body">
            <div class="x_title">
                <h3>Reporte pagos por corresponsal</h3>
                <div class="clearfix"></div>
            </div>

            <p class="text-muted ci-descripcion">
                Consulte cuántos pagos se realizaron por corresponsal (<strong>OXXO</strong>, <strong>PAYCASH</strong> o <strong>BanCoppel</strong>)
                en el rango de fechas seleccionado. Solo se muestran créditos/ciclos con al menos <strong>20 pagos</strong>.
            </p>

            <div class="panel-card ft-toolbar ci-toolbar" style="margin-bottom: 16px;">
                <div class="ft-toolbar-inner">
                    <div class="ci-field ci-field-fecha-cierre">
                        <label class="ft-tb-lbl" for="fechaInicial">
                            <i class="fa fa-calendar"></i> Fecha inicial
                        </label>
                        <input type="date" id="fechaInicial" class="form-control ci-control"
                            value="<?= htmlspecialchars($fechaInicial, ENT_QUOTES, 'UTF-8'); ?>"
                            max="<?= htmlspecialchars($fechaMaxima, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="ft-toolbar-sep" aria-hidden="true"></div>
                    <div class="ci-field ci-field-fecha-cierre">
                        <label class="ft-tb-lbl" for="fechaFinal">
                            <i class="fa fa-calendar"></i> Fecha final
                        </label>
                        <input type="date" id="fechaFinal" class="form-control ci-control"
                            value="<?= htmlspecialchars($fechaFinal, ENT_QUOTES, 'UTF-8'); ?>"
                            max="<?= htmlspecialchars($fechaMaxima, ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="ft-toolbar-sep" aria-hidden="true"></div>
                    <div class="ci-field ci-field-acciones">
                        <span class="ft-tb-lbl ci-lbl-spacer" aria-hidden="true">&nbsp;</span>
                        <div class="ci-acciones-line">
                            <button type="button" id="buscar" class="btn btn-primary">
                                <i class="fa fa-search"></i> Buscar
                            </button>
                            <button type="button" id="exportar" class="btn btn-success">
                                <i class="fa fa-file-excel-o"></i> Exportar a Excel
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="panel-card">
                <div class="head">
                    <h4><i class="fa fa-list-alt"></i> Resultados</h4>
                    <div class="pgl-head-badges" id="conteoCorresponsales" aria-live="polite"></div>
                </div>
                <div class="body">
                    <div class="ft-vacio pgl-vacio cd-sin-consulta" id="reporteSinConsulta">
                        <div class="pgl-vacio-icon"><i class="fa fa-bar-chart"></i></div>
                        <h4>Sin consulta activa</h4>
                        <p>Seleccione el rango de fechas y presione Buscar.</p>
                    </div>

                    <div class="cd-contenido resultado" id="reporteContenido" style="display: none;">
                        <table class="table table-striped table-bordered table-hover" id="reportePagosCorresponsal">
                            <thead>
                                <tr>
                                    <th>Crédito</th>
                                    <th>Ciclo</th>
                                    <th>Grupo</th>
                                    <th>Cód. Región</th>
                                    <th>Región</th>
                                    <th>Cód. Sucursal</th>
                                    <th>Sucursal</th>
                                    <th>Corresponsal</th>
                                    <th class="cd-num">Pagos</th>
                                    <th class="cd-num">Total ciclo</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?= $footer; ?>
