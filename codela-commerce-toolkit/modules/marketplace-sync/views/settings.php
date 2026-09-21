<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$raw = codela_b64_unserialize( get_option( 'codela_marketplace_sync_settings', null ) );
$s = array_merge( [
    'enabled'      => 0,
    'csv_url'      => '',
    'delimiter'    => ',',
    'sku_col'      => 'sku',
    'stock_col'    => 'stock',
    'price_col'    => 'price',
    'update_stock' => 1,
    'update_price' => 1,
], is_array( $raw ) ? $raw : [] );
if ( function_exists( 'codela_sanitize_settings' ) ) { $s = codela_sanitize_settings( $s ); }

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'marketplace-sync' ) : false;
?>


<div class="cdl-flex-col cdl-gap-4">

    <?php if ( ! $is_active ) : ?>
    <div class="cdl-submodule-inactive-banner">
        <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
        <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="marketplace-sync"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
    </div>
    <?php endif; ?>

    <!-- Kart 2: Manuel CSV Yükleme (AJAX — form değil) -->
    <div class="codela-card">
        <div class="codela-card-head">
            <div class="cdl-card-head-row">
                <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'upload' ) ); ?></span>
                <div class="cdl-card-head-text">
                    <h3><?php esc_html_e( 'Manual CSV Upload', 'codela-commerce-toolkit' ); ?></h3>
                    <span class="cdl-sub"><?php esc_html_e( 'Upload a CSV file to instantly update product stock and regular prices.', 'codela-commerce-toolkit' ); ?></span>
                </div>
            </div>
        </div>
        <div class="codela-card-body">
            <div class="cdl-drop-zone" id="cdl-drop-zone">
                <input type="file" id="cdl-csv-file" accept=".csv">
                <div class="cdl-drop-icon">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                </div>
                <div class="cdl-drop-title"><?php esc_html_e( 'Select or Drag CSV File', 'codela-commerce-toolkit' ); ?></div>
                <div class="cdl-drop-sub"><?php esc_html_e( 'Stock and prices are updated instantly.', 'codela-commerce-toolkit' ); ?></div>
            </div>
            <div class="cdl-upload-progress" id="cdl-upload-progress">
                <div class="cdl-upload-spinner"></div>
                <div class="cdl-upload-label"><?php esc_html_e( 'Matching...', 'codela-commerce-toolkit' ); ?></div>
            </div>
            <!-- Preview panel (shown after dry-run analysis) -->
            <div id="cdl-sync-preview" style="display:none">
                <div id="cdl-preview-stats" class="cdl-preview-stats-row"></div>
                <div id="cdl-preview-table-wrap"></div>
                <div id="cdl-errors-table-wrap"></div>
                <div class="cdl-preview-actions">
                    <button type="button" id="cdl-preview-confirm" class="codela-btn codela-btn--save">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <?php esc_html_e( 'Confirm & Update', 'codela-commerce-toolkit' ); ?>
                    </button>
                    <button type="button" id="cdl-preview-cancel" class="cdl-btn-secondary">
                        <?php esc_html_e( 'Cancel', 'codela-commerce-toolkit' ); ?>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Kart 1: Otomatik Senkron -->
    <form id="cdl-marketplace-form" method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>">
        <input type="hidden" name="action" value="codela_save_module_settings">
        <input type="hidden" name="codela_module_slug" value="marketplace-sync">
        <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

        <div class="codela-card <?php echo esc_attr( empty( $s['enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Auto Sync', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Automatically updates stock/price from a URL via hourly cron.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'CSV Feed URL', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="csv_url" value="<?php echo esc_attr( $s['csv_url'] ); ?>" placeholder="https://site.com/export.csv">
                            <p class="cdl-hint"><?php esc_html_e( 'This HTTPS URL is automatically fetched every hour.', 'codela-commerce-toolkit' ); ?></p>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-cols-3 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'SKU Column', 'codela-commerce-toolkit' ); ?></label>
                                <input type="text" name="sku_col" value="<?php echo esc_attr( $s['sku_col'] ); ?>" placeholder="sku">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Stock Column', 'codela-commerce-toolkit' ); ?></label>
                                <input type="text" name="stock_col" value="<?php echo esc_attr( $s['stock_col'] ); ?>" placeholder="stock">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Price Column', 'codela-commerce-toolkit' ); ?></label>
                                <input type="text" name="price_col" value="<?php echo esc_attr( $s['price_col'] ); ?>" placeholder="price">
                            </div>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Column Separator', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="delimiter" value="<?php echo esc_attr( $s['delimiter'] ); ?>" placeholder=",">
                            <p class="cdl-hint"><?php esc_html_e( 'Usually comma (,) or semicolon (;).', 'codela-commerce-toolkit' ); ?></p>
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Update Stock', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Updates product stock with the stock values from the CSV.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="update_stock" value="1" <?php checked( ! empty( $s['update_stock'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Update Price', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Updates product prices with the price values from the CSV.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="update_price" value="1" <?php checked( ! empty( $s['update_price'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                </div>
            </div>
        </div>
    </form>

</div><!-- /.cdl-flex-col -->

<div class="codela-save-bar">
    <button type="submit" form="cdl-marketplace-form" class="codela-btn codela-btn--save">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
        <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
    </button>
    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=codela_marketplace_export' ), 'codela_marketplace_export' ) ); ?>" class="cdl-btn-secondary">
        <?php echo wp_kses_post( codela_render_icon( 'download' ) ); ?>
        <?php esc_html_e( 'Download CSV', 'codela-commerce-toolkit' ); ?>
    </a>
</div>

<?php codela_enqueue_inline_style( 'codela-inline-style-3742050df6', codela_capture_output( static function() { ?>.cdl-preview-stats-row{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:14px}
.cdl-preview-stat{padding:6px 14px;border-radius:6px;font-size:13px}
.cdl-stat-update{background:#e8f5e9;color:#2e7d32}
.cdl-stat-same{background:#f5f5f5;color:#555}
.cdl-stat-miss{background:#fff3e0;color:#e65100}
.cdl-preview-table-title{margin:0 0 6px;font-size:13px}
.cdl-preview-table-scroll{overflow-x:auto;margin-bottom:16px}
.cdl-preview-table{width:100%;border-collapse:collapse;font-size:12px}
.cdl-preview-table th,.cdl-preview-table td{padding:6px 10px;border:1px solid #e0e0e0;text-align:left;white-space:nowrap}
.cdl-preview-table thead th{background:#f7f7f7;font-weight:600}
.cdl-table-errors thead th{background:#fff8f5}
.cdl-val-old{color:#999;text-decoration:line-through}
.cdl-val-new{color:#2e7d32;font-weight:600}
.cdl-preview-actions{display:flex;gap:10px;margin-top:16px;padding-top:14px;border-top:1px solid #eee}<?php } )  ); ?>
<?php codela_enqueue_inline_script( 'codela-inline-script-2e1c1e998f', codela_capture_output( static function() { ?>(function(){
    var ajaxUrl      = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';
    var previewNonce = '<?php echo esc_js( wp_create_nonce( 'codela_marketplace_preview_sync' ) ); ?>';
    var syncNonce    = '<?php echo esc_js( wp_create_nonce( 'codela_marketplace_manual_sync' ) ); ?>';

    var dropZone    = document.getElementById('cdl-drop-zone');
    var fileInput   = document.getElementById('cdl-csv-file');
    var progress    = document.getElementById('cdl-upload-progress');
    var previewWrap = document.getElementById('cdl-sync-preview');
    var pendingFile = null;

    if (!dropZone || !fileInput || !previewWrap) return;

    dropZone.addEventListener('dragover', function(e){ e.preventDefault(); dropZone.classList.add('dragover'); });
    dropZone.addEventListener('dragleave', function(){ dropZone.classList.remove('dragover'); });
    dropZone.addEventListener('drop', function(e){
        e.preventDefault();
        dropZone.classList.remove('dragover');
        var file = e.dataTransfer && e.dataTransfer.files[0];
        if (file) startPreview(file);
    });
    fileInput.addEventListener('change', function(e){
        var file = e.target.files[0];
        if (file) startPreview(file);
    });

    function startPreview(file) {
        pendingFile = file;
        dropZone.style.display = 'none';
        previewWrap.style.display = 'none';
        progress.style.display = 'block';

        var fd = new FormData();
        fd.append('action', 'codela_marketplace_preview_sync');
        fd.append('nonce', previewNonce);
        fd.append('csv_file', file);

        fetch(ajaxUrl, { method: 'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(d){
                progress.style.display = 'none';
                if (!d.success) {
                    showToast(typeof d.data === 'string' ? d.data : '<?php echo esc_js( __( 'An error occurred.', 'codela-commerce-toolkit' ) ); ?>', false);
                    resetState();
                    return;
                }
                renderPreview(d.data);
            })
            .catch(function(){
                progress.style.display = 'none';
                showToast('<?php echo esc_js( __( 'Connection error.', 'codela-commerce-toolkit' ) ); ?>', false);
                resetState();
            });
    }

    function renderPreview(data) {
        var stats    = document.getElementById('cdl-preview-stats');
        var tblWrap  = document.getElementById('cdl-preview-table-wrap');
        var errWrap  = document.getElementById('cdl-errors-table-wrap');

        stats.innerHTML =
            '<span class="cdl-preview-stat cdl-stat-update"><strong>' + data.updated   + '</strong> <?php echo esc_js( __( 'will be updated', 'codela-commerce-toolkit' ) ); ?></span>' +
            '<span class="cdl-preview-stat cdl-stat-same"><strong>'   + data.unchanged + '</strong> <?php echo esc_js( __( 'unchanged', 'codela-commerce-toolkit' ) ); ?></span>'   +
            '<span class="cdl-preview-stat cdl-stat-miss"><strong>'   + data.not_found + '</strong> <?php echo esc_js( __( 'not found', 'codela-commerce-toolkit' ) ); ?></span>';

        if (data.preview && data.preview.length > 0) {
            var rows    = data.preview.slice(0, 100);
            var more    = data.preview.length > 100 ? ' <em>(<?php echo esc_js( __( 'first 100 shown, total:', 'codela-commerce-toolkit' ) ); ?> ' + data.preview.length + ')</em>' : '';
            var html    = '<p class="cdl-preview-table-title"><strong><?php echo esc_js( __( 'Products to be Updated', 'codela-commerce-toolkit' ) ); ?></strong>' + more + '</p>' +
                          '<div class="cdl-preview-table-scroll"><table class="cdl-preview-table"><thead><tr>' +
                          '<th>#</th><th>SKU</th><th><?php echo esc_js( __( 'Product', 'codela-commerce-toolkit' ) ); ?></th>' +
                          '<th><?php echo esc_js( __( 'Stock', 'codela-commerce-toolkit' ) ); ?></th>' +
                          '<th><?php echo esc_js( __( 'Price', 'codela-commerce-toolkit' ) ); ?></th>' +
                          '</tr></thead><tbody>';
            rows.forEach(function(r){
                var stockCell = r.stock_after !== null
                    ? '<span class="cdl-val-old">' + esc(r.stock_before !== null ? r.stock_before : '—') + '</span> → <span class="cdl-val-new">' + esc(r.stock_after) + '</span>'
                    : esc(r.stock_before !== null ? r.stock_before : '—');
                var priceCell = r.price_after !== null
                    ? '<span class="cdl-val-old">' + esc(r.price_before !== null ? r.price_before : '—') + '</span> → <span class="cdl-val-new">' + esc(r.price_after) + '</span>'
                    : esc(r.price_before !== null ? r.price_before : '—');
                html += '<tr><td>' + esc(r.row) + '</td><td>' + esc(r.sku) + '</td><td>' + esc(r.name) + '</td><td>' + stockCell + '</td><td>' + priceCell + '</td></tr>';
            });
            html += '</tbody></table></div>';
            tblWrap.innerHTML = html;
        } else {
            tblWrap.innerHTML = '';
        }

        if (data.errors && data.errors.length > 0) {
            var reasonMap = {
                not_found: '<?php echo esc_js( __( 'Product not found (no SKU match)', 'codela-commerce-toolkit' ) ); ?>',
                no_sku:    '<?php echo esc_js( __( 'SKU column is empty', 'codela-commerce-toolkit' ) ); ?>'
            };
            var eHtml = '<p class="cdl-preview-table-title"><strong><?php echo esc_js( __( 'Rows with Issues', 'codela-commerce-toolkit' ) ); ?></strong></p>' +
                        '<div class="cdl-preview-table-scroll"><table class="cdl-preview-table cdl-table-errors"><thead><tr>' +
                        '<th><?php echo esc_js( __( 'Row', 'codela-commerce-toolkit' ) ); ?></th>' +
                        '<th>SKU</th>' +
                        '<th><?php echo esc_js( __( 'Issue', 'codela-commerce-toolkit' ) ); ?></th>' +
                        '</tr></thead><tbody>';
            data.errors.forEach(function(e){
                eHtml += '<tr><td>' + esc(e.row) + '</td><td>' + esc(e.sku || '—') + '</td><td>' + esc(reasonMap[e.reason] || e.reason) + '</td></tr>';
            });
            eHtml += '</tbody></table></div>';
            errWrap.innerHTML = eHtml;
        } else {
            errWrap.innerHTML = '';
        }

        previewWrap.style.display = '';
    }

    function confirmSync() {
        if (!pendingFile) return;
        previewWrap.style.display = 'none';
        progress.style.display = 'block';

        var fd = new FormData();
        fd.append('action', 'codela_marketplace_manual_sync');
        fd.append('nonce', syncNonce);
        fd.append('csv_file', pendingFile);

        fetch(ajaxUrl, { method: 'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(d){
                progress.style.display = 'none';
                var msg = d.success ? (d.data && d.data.message ? d.data.message : d.data) : (typeof d.data === 'string' ? d.data : '<?php echo esc_js( __( 'An error occurred.', 'codela-commerce-toolkit' ) ); ?>');
                showToast(msg, d.success);
                resetState();
            })
            .catch(function(){
                progress.style.display = 'none';
                showToast('<?php echo esc_js( __( 'Connection error.', 'codela-commerce-toolkit' ) ); ?>', false);
                resetState();
            });
    }

    function resetState() {
        pendingFile = null;
        fileInput.value = '';
        dropZone.style.display = '';
    }

    function showToast(msg, success) {
        var toast = document.createElement('div');
        toast.className = 'cdl-toast' + (success ? '' : ' cdl-toast-error');
        toast.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg><span></span>';
        toast.querySelector('span').textContent = msg;
        document.body.appendChild(toast);
        setTimeout(function(){ toast.classList.add('cdl-toast-hide'); setTimeout(function(){ toast.remove(); }, 500); }, 4000);
    }

    function esc(str) {
        return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    document.getElementById('cdl-preview-confirm').addEventListener('click', confirmSync);
    document.getElementById('cdl-preview-cancel').addEventListener('click', function(){ pendingFile = null; previewWrap.style.display = 'none'; resetState(); });
})();<?php } )  ); ?>
