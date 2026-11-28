<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$appearance_mode = sanitize_key( (string) ( $gs['appearance_mode'] ?? 'light' ) );
if ( ! in_array( $appearance_mode, [ 'light', 'dark' ], true ) ) {
    $appearance_mode = 'light';
}
$brain_autonomy_enabled = ! empty( $gs['brain_autonomy_enabled'] );
$brain_email_enabled    = ! array_key_exists( 'brain_email_alerts_enabled', (array) $gs ) || ! empty( $gs['brain_email_alerts_enabled'] );
$brain_email_min        = sanitize_key( (string) ( $gs['brain_email_min_severity'] ?? 'warning' ) );
if ( ! in_array( $brain_email_min, [ 'warning', 'critical' ], true ) ) {
    $brain_email_min = 'warning';
}
?>

<?php if ( false ) : ?>
    <div class="cdl-toast">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
        <span><?php esc_html_e( 'Settings saved successfully.', 'codela-commerce-toolkit' ); ?></span>
    </div>
<?php endif; ?>

<form id="codela-global-settings-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_global_settings">
    <?php wp_nonce_field( 'codela_save_global_settings', '_wpnonce' ); ?>

    <div class="codela-card">
        
        <div class="codela-card-head">
            <div class="cdl-card-head-row">
                <span class="cdl-card-icon">
                    <?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'settings' ) : '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>' ); ?>
                </span>
                <div style="display: flex; flex-direction: column; justify-content: center; margin-left: 0;">
                    <h3 style="margin: 0; padding: 0;"><?php esc_html_e( 'General Settings', 'codela-commerce-toolkit' ); ?></h3>
                    <span class="cdl-sub" style="margin: 2px 0 0 0; text-align: left;"><?php esc_html_e( 'Manage your store\'s regional infrastructure and templates here.', 'codela-commerce-toolkit' ); ?></span>
                </div>
            </div>
        </div>

        <div class="codela-card-body" style="padding: 0;">
            <div class="cdl-list-group" style="border: none; box-shadow: none; border-radius: 0 0 16px 16px; background: transparent;">
                
                <?php
                $current_region = $gs['region'] ?? 'global';
                $region_cards = [
                    'TR'     => [ 'emoji' => 'TR', 'title' => __( 'Turkey', 'codela-commerce-toolkit' ), 'desc' => __( 'VKN/TCKN, Local carriers', 'codela-commerce-toolkit' ) ],
                    'EU'     => [ 'emoji' => 'EU', 'title' => __( 'European Union', 'codela-commerce-toolkit' ), 'desc' => __( 'VAT, GDPR templates', 'codela-commerce-toolkit' ) ],
                    'US'     => [ 'emoji' => 'US', 'title' => __( 'United States', 'codela-commerce-toolkit' ), 'desc' => __( 'State system, US templates', 'codela-commerce-toolkit' ) ],
                    'global' => [ 'emoji' => 'GL', 'title' => __( 'Global', 'codela-commerce-toolkit' ), 'desc' => __( 'Standard business rules', 'codela-commerce-toolkit' ) ],
                ];
                
                $active_title = $region_cards[$current_region]['title'] ?? 'Global';
                $active_emoji = $region_cards[$current_region]['emoji'] ?? 'GL';

                $tpl_loaded_region = (string) get_option( 'codela_template_loaded_region', '' );
                if ( ! in_array( $tpl_loaded_region, [ 'TR', 'EU', 'US', 'global' ], true ) ) {
                    $tpl_loaded_region = '';
                }
                $tpl_in_sync = ! empty( $tpl_loaded_region ) && $tpl_loaded_region === $current_region;
                $tpl_label   = ! empty( $tpl_loaded_region ) && isset( $region_cards[ $tpl_loaded_region ] )
                    ? $region_cards[ $tpl_loaded_region ]['emoji'] . ' ' . $region_cards[ $tpl_loaded_region ]['title']
                    : '';
                ?>
                <input type="hidden" name="region" id="cdl-hidden-region" value="<?php echo esc_attr( $current_region ); ?>">

                <div class="cdl-list-item cdl-list-item--col cdl-appearance-row" style="border-bottom: 1px solid rgba(0,0,0,0.05);">
                    <div class="cdl-appearance-row__head">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Appearance Mode', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Choose the Codela admin interface theme.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-appearance-toggle" role="radiogroup" aria-label="<?php esc_attr_e( 'Appearance Mode', 'codela-commerce-toolkit' ); ?>">
                            <div class="cdl-appearance-option">
                                <input type="radio" name="appearance_mode" id="cdl-mode-light" value="light" <?php checked( $appearance_mode, 'light' ); ?>>
                                <label class="cdl-appearance-label" for="cdl-mode-light">
                                    <span class="cdl-appearance-chip cdl-appearance-chip--light" aria-hidden="true"><span class="bar"></span><span class="bar"></span><span class="bar"></span></span>
                                    <?php esc_html_e( 'Light', 'codela-commerce-toolkit' ); ?>
                                </label>
                            </div>
                            <div class="cdl-appearance-option">
                                <input type="radio" name="appearance_mode" id="cdl-mode-dark" value="dark" <?php checked( $appearance_mode, 'dark' ); ?>>
                                <label class="cdl-appearance-label" for="cdl-mode-dark">
                                    <span class="cdl-appearance-chip cdl-appearance-chip--dark" aria-hidden="true"><span class="bar"></span><span class="bar"></span><span class="bar"></span></span>
                                    <?php esc_html_e( 'Dark', 'codela-commerce-toolkit' ); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="cdl-list-item" style="border-bottom: 1px solid rgba(0,0,0,0.05);">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Debug Mode', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'Enables developer logs. Only activate when troubleshooting a technical issue.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch">
                        <input type="checkbox" name="debug" value="1" <?php checked( $debug ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>

                <input type="hidden" name="brain_autonomy_enabled" id="cdl-hidden-brain-autonomy" value="<?php echo esc_attr( $brain_autonomy_enabled ? '1' : '0' ); ?>">

                <div class="cdl-list-item cdl-brain-trigger" id="cdl-open-brain-modal" style="cursor:pointer; border-bottom: 1px solid rgba(0,0,0,0.05);">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Brain Assistance', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'Control safe technical fixes and which Brain alerts reach your inbox.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <div class="cdl-current-region-display">
                        <span id="cdl-brain-summary-text" style="font-size:12px; color:#64748b;"><?php echo esc_html( ( $brain_autonomy_enabled || $brain_email_enabled ) ? __( 'Active', 'codela-commerce-toolkit' ) : __( 'Inactive', 'codela-commerce-toolkit' ) ); ?></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </div>
                </div>

                <div class="cdl-list-item cdl-region-trigger" id="cdl-open-region-modal">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Site Region', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'Email, WhatsApp and invoice templates are automatically configured based on this selection.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    
                    <div class="cdl-current-region-display">
                        <span id="cdl-selected-region-text"><?php echo esc_html( $active_emoji . ' ' . $active_title ); ?></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </div>
                </div>

                <div class="cdl-list-item cdl-template-trigger" id="cdl-open-template-modal" style="cursor:pointer;">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Template Management', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'Fill empty fields, load region defaults or clear all templates.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <div class="cdl-current-region-display">
                        <?php if ( $tpl_label ) : ?>
                            <span<?php if ( ! $tpl_in_sync ) : ?> style="color:#ef4444;"<?php endif; ?>><?php echo esc_html( $tpl_label ); ?></span>
                        <?php else : ?>
                            <span style="color:#94a3b8;"><?php esc_html_e( 'Not loaded', 'codela-commerce-toolkit' ); ?></span>
                        <?php endif; ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </div>
                </div>

                <div id="cdl-template-result-wrap" class="cdl-hidden">
                    <div id="codela-preset-result" style="margin:0 20px 12px; padding:14px 16px; border-radius:12px; border:1px solid rgba(0,0,0,0.08); background:#f8fafc; box-sizing:border-box;">
                        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                            <strong id="codela-preset-status" style="font-size:13px; color:#0f172a;"><?php esc_html_e( 'Ready', 'codela-commerce-toolkit' ); ?></strong>
                            <span id="codela-preset-percent" style="font-size:12px; color:#64748b; font-weight:bold;">0%</span>
                        </div>
                        <div style="height:4px; background:rgba(0,0,0,0.06); border-radius:999px; overflow:hidden; margin-bottom:10px;">
                            <div id="codela-preset-progress" style="width:0%; height:100%; background:var(--accent); border-radius:999px; transition:width 0.3s;"></div>
                        </div>
                        <div id="codela-preset-summary" style="font-size:12px; color:#64748b;"></div>
                        <div id="codela-preset-log" style="display:flex; flex-direction:row; flex-wrap:wrap; gap:5px; margin-top:8px;"></div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <?php if ( 'codela-storefront' === get_template() ) : ?>
    <div class="codela-card" id="cdl-storefront-design">
        <div class="codela-card-head"><h3><?php esc_html_e( 'Storefront design', 'codela-commerce-toolkit' ); ?></h3></div>
        <div class="codela-card-body">
            <div class="cdl-theme-field"><label for="cdl-storefront-accent">Vurgu rengi</label><input type="color" id="cdl-storefront-accent" name="sf_accent" value="<?php echo esc_attr( \Codela\Includes\StoreAppearance::get_accent_color() ); ?>"></div>
            <p>Tema ve Codela bileşenleri aynı rengi kullanır.</p>
        </div>
    </div>
    <?php else : ?>
    <?php
    $sf_design  = function_exists( 'codela_storefront_design' ) ? codela_storefront_design() : [ 'fit' => 'auto', 'corner' => 'round', 'font' => 'theme' ];
    $sf_corners = function_exists( 'codela_storefront_corners' ) ? codela_storefront_corners() : [];
    $sf_fonts   = function_exists( 'codela_storefront_fonts' ) ? codela_storefront_fonts() : [];
    $sf_fits    = [
        'auto'   => [ 'title' => __( 'Automatic', 'codela-commerce-toolkit' ), 'ref' => __( 'Corners are detected from your theme once and used on every page.', 'codela-commerce-toolkit' ) ],
        'manual' => [ 'title' => __( 'Manual', 'codela-commerce-toolkit' ),    'ref' => __( 'Choose the corners and font yourself.', 'codela-commerce-toolkit' ) ],
    ];
    ?>
    <div class="codela-card" id="cdl-storefront-design">
        <div class="codela-card-head">
            <div class="cdl-card-head-row">
                <span class="cdl-card-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'zap' ) : '' ); ?></span>
                <div class="cdl-card-head-text">
                    <h3><?php esc_html_e( 'Storefront design', 'codela-commerce-toolkit' ); ?></h3>
                    <span class="cdl-sub"><?php esc_html_e( 'Shared by every Codela component on your storefront: conversion widgets, product gallery and sticky cart bar.', 'codela-commerce-toolkit' ); ?></span>
                </div>
            </div>
        </div>
        <div class="codela-card-body cdl-p-0">
            <div class="cdl-list-group">
                <div class="cdl-list-item cdl-list-item--col">
                    <div class="cdl-list-info" style="margin-bottom:10px;">
                        <strong><?php esc_html_e( 'Theme fit', 'codela-commerce-toolkit' ); ?></strong>
                    </div>
                    <div class="cdl-design-grid cdl-w-full">
                        <?php foreach ( $sf_fits as $sf_key => $sf_meta ) : ?>
                        <label class="cdl-select-card cdl-design-card <?php echo esc_attr( $sf_design['fit'] === $sf_key ? 'is-active' : '' ); ?>">
                            <input type="radio" name="sf_fit" value="<?php echo esc_attr( $sf_key ); ?>" <?php checked( $sf_design['fit'], $sf_key ); ?>>
                            <div class="cdl-select-card__indicator"><svg width="11" height="11" viewBox="0 0 11 11" fill="none"><path d="M1 5l3 3 6-6" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
                            <div class="cdl-select-card__body">
                                <span class="cdl-design-title"><?php echo esc_html( $sf_meta['title'] ); ?></span>
                                <span class="cdl-sub" style="font-size:11px;"><?php echo esc_html( $sf_meta['ref'] ); ?></span>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="cdl-list-item cdl-sf-auto" <?php echo 'manual' === $sf_design['fit'] ? 'hidden' : ''; ?>>
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Detected from your theme', 'codela-commerce-toolkit' ); ?></strong>
                        <span id="cdl-sf-detected" data-detected="<?php echo esc_attr( $sf_design['detected'] ); ?>"><?php
                        if ( '' !== $sf_design['detected'] ) {
                            echo esc_html( codela_storefront_detected_label( $sf_design['detected'] ) . ' · ' . wp_date( get_option( 'date_format' ), $sf_design['detected_at'] ?: time() ) );
                        } else {
                            esc_html_e( 'Not detected yet.', 'codela-commerce-toolkit' );
                        }
                        ?></span>
                    </div>
                    <button type="button" class="codela-btn codela-btn--secondary" id="cdl-sf-detect"
                        data-url="<?php echo esc_url( codela_storefront_detect_url() ); ?>"
                        data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
                        data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_storefront_detect' ) ); ?>"
                        data-busy="<?php esc_attr_e( 'Detecting…', 'codela-commerce-toolkit' ); ?>"
                        data-fail="<?php esc_attr_e( 'No add-to-cart button was found on your store. Choose the corners manually.', 'codela-commerce-toolkit' ); ?>"><?php esc_html_e( 'Detect again', 'codela-commerce-toolkit' ); ?></button>
                </div>
                <div class="cdl-list-item cdl-sf-manual" <?php echo 'manual' === $sf_design['fit'] ? '' : 'hidden'; ?>>
                    <div class="cdl-list-info"><strong><?php esc_html_e( 'Corners', 'codela-commerce-toolkit' ); ?></strong></div>
                    <div class="cdl-sf-corners" role="radiogroup" aria-label="<?php esc_attr_e( 'Corners', 'codela-commerce-toolkit' ); ?>">
                        <?php foreach ( $sf_corners as $sf_key => $sf_meta ) : ?>
                        <label class="cdl-sf-corner <?php echo esc_attr( $sf_design['corner'] === $sf_key ? 'is-active' : '' ); ?>">
                            <input type="radio" name="sf_corner" value="<?php echo esc_attr( $sf_key ); ?>" <?php checked( $sf_design['corner'], $sf_key ); ?>>
                            <span class="cdl-sf-corner__shape" style="border-radius:<?php echo esc_attr( 'pill' === $sf_key ? '999px' : $sf_meta['radius'] ); ?>"></span>
                            <span class="cdl-sf-corner__label"><?php echo esc_html( $sf_meta['label'] ); ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="cdl-list-item cdl-sf-manual" <?php echo 'manual' === $sf_design['fit'] ? '' : 'hidden'; ?>>
                    <div class="cdl-list-info"><strong><?php esc_html_e( 'Font', 'codela-commerce-toolkit' ); ?></strong></div>
                    <select name="sf_font" class="cdl-sf-font">
                        <?php foreach ( $sf_fonts as $sf_key => $sf_meta ) : ?>
                        <option value="<?php echo esc_attr( $sf_key ); ?>" <?php selected( $sf_design['font'], $sf_key ); ?>><?php echo esc_html( $sf_meta['label'] ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>
    <?php codela_enqueue_inline_style( 'codela-storefront-design-admin', '.cdl-sf-manual,.cdl-sf-auto{align-items:center}.cdl-sf-manual[hidden],.cdl-sf-auto[hidden]{display:none!important}#cdl-sf-detected{font-variant-numeric:tabular-nums}#cdl-storefront-design select.cdl-sf-font{width:220px!important;max-width:100%;flex:0 0 auto}.cdl-sf-corners{display:flex;flex-wrap:wrap;gap:8px}.cdl-sf-corner{position:relative;display:flex;align-items:center;gap:8px;padding:7px 12px 7px 9px;border:1px solid rgba(15,23,42,.12);border-radius:10px;cursor:pointer;background:#fff;transition:border-color .15s,box-shadow .15s}.cdl-sf-corner input{position:absolute;opacity:0;pointer-events:none}.cdl-sf-corner__shape{width:26px;height:16px;border:1.5px solid #6e6e73;background:#f5f5f7;flex-shrink:0}.cdl-sf-corner__label{font-size:12.5px;font-weight:500}.cdl-sf-corner.is-active{border-color:var(--accent);box-shadow:0 0 0 1px var(--accent)}.cdl-sf-corner.is-active .cdl-sf-corner__shape{border-color:var(--accent)}.cdl-sf-corner:focus-within{box-shadow:0 0 0 3px var(--accent-soft)}' ); ?>
    <?php
    // Detect the theme's corner radius from a product page loaded in a hidden
    // frame (same site) and save it; runs on its own when nothing is saved yet.
    codela_enqueue_inline_script( 'codela-storefront-detect', '(function(){
  var btn=document.getElementById(\'cdl-sf-detect\'), out=document.getElementById(\'cdl-sf-detected\');
  if(!btn||!out) return;
  var SEL=[\'.single_add_to_cart_button\',\'form.cart button[type="submit"]\',\'.add_to_cart_button\',\'.woocommerce a.button\',\'.woocommerce button.button\'];
  function measure(doc){
    for(var i=0;i<SEL.length;i++){var el=doc.querySelector(SEL[i]); if(el&&el.getBoundingClientRect().height>0){
      var cs=doc.defaultView.getComputedStyle(el), raw=cs.borderTopLeftRadius||\'\', r=parseFloat(raw)||0, h=el.getBoundingClientRect().height||40;
      var pill=raw.indexOf(\'%\')!==-1?r>=25:r>=h/2-1; return pill?\'pill\':String(Math.round(r));}}
    return \'\';
  }
  function detect(){
    var label=btn.textContent; btn.disabled=true; btn.textContent=btn.dataset.busy;
    var f=document.createElement(\'iframe\'); f.setAttribute(\'aria-hidden\',\'true\'); f.tabIndex=-1;
    f.style.cssText=\'position:absolute;left:-10000px;top:0;width:1280px;height:900px;border:0;visibility:hidden\';
    var done=false, finish=function(radius){ if(done) return; done=true; f.remove(); btn.disabled=false; btn.textContent=label;
      if(!radius){ out.textContent=btn.dataset.fail; return; }
      var b=new FormData(); b.append(\'action\',\'codela_storefront_detect\'); b.append(\'nonce\',btn.dataset.nonce); b.append(\'radius\',radius);
      fetch(btn.dataset.ajax,{method:\'POST\',credentials:\'same-origin\',body:b}).then(function(r){return r.json();}).then(function(j){
        if(j&&j.success){ out.dataset.detected=j.data.radius; out.textContent=j.data.label; }
      }).catch(function(){});
    };
    f.onload=function(){ var tries=0; (function poll(){ var v=\'\'; try{ v=measure(f.contentDocument); }catch(e){}
      if(v||tries++>15) finish(v); else setTimeout(poll,200); })(); };
    setTimeout(function(){ finish(\'\'); },15000);
    f.src=btn.dataset.url; document.body.appendChild(f);
  }
  btn.addEventListener(\'click\',detect);
  var auto=document.querySelector(\'#cdl-storefront-design input[name="sf_fit"][value="auto"]\');
  if(auto&&auto.checked&&!out.dataset.detected) detect();
})();', [] );
    ?>
    <?php codela_enqueue_inline_script( 'codela-storefront-design-admin', 'document.querySelectorAll(\'#cdl-storefront-design input[type="radio"]\').forEach(function(r){r.addEventListener("change",function(){var name=this.name;document.querySelectorAll(\'#cdl-storefront-design input[name="\'+name+\'"]\').forEach(function(o){var c=o.closest(".cdl-design-card, .cdl-sf-corner");if(c)c.classList.toggle("is-active",o.checked);});if(name==="sf_fit"){var m=this.value==="manual"&&this.checked;document.querySelectorAll(".cdl-sf-manual").forEach(function(row){row.hidden=!m;});document.querySelectorAll(".cdl-sf-auto").forEach(function(row){row.hidden=m;});}});});', [] ); ?>

    <?php endif; ?>

    <?php if ( function_exists( 'codela_public_contact' ) ) : $public_contact = codela_public_contact(); ?>
    <div class="codela-card">
        <div class="codela-card-head"><div class="cdl-card-head-row"><span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'mail' ) ); ?></span><div class="cdl-card-head-text"><h3><?php esc_html_e( 'Public business contact', 'codela-commerce-toolkit' ); ?></h3><span class="cdl-sub"><?php esc_html_e( 'Shared defaults for public contact links. Page-specific values can override these defaults.', 'codela-commerce-toolkit' ); ?></span></div></div></div>
        <div class="codela-card-body">
            <div class="cdl-grid-2">
            <?php foreach ( [ 'phone' => __( 'Phone (country code)', 'codela-commerce-toolkit' ), 'whatsapp' => 'WhatsApp', 'email' => __( 'Email', 'codela-commerce-toolkit' ), 'district' => __( 'District', 'codela-commerce-toolkit' ), 'region' => __( 'City', 'codela-commerce-toolkit' ), 'country' => __( 'Country code', 'codela-commerce-toolkit' ), 'area_lat' => __( 'Map latitude', 'codela-commerce-toolkit' ), 'area_lon' => __( 'Map longitude', 'codela-commerce-toolkit' ) ] as $contact_key => $contact_label ) : ?>
                <label class="cdl-field"><span class="cdl-label"><?php echo esc_html( $contact_label ); ?></span><input class="cdl-input" type="<?php echo esc_attr( 'email' === $contact_key ? 'email' : ( in_array( $contact_key, [ 'phone', 'whatsapp' ], true ) ? 'tel' : 'text' ) ); ?>" name="codela_public_contact[<?php echo esc_attr( $contact_key ); ?>]" value="<?php echo esc_attr( $public_contact[ $contact_key ] ); ?>"></label>
            <?php endforeach; ?>
            </div>
            <p class="cdl-hint"><?php esc_html_e( 'Public contact data is separate from customer billing and private legal addresses.', 'codela-commerce-toolkit' ); ?></p>
        </div>
    </div>
    <?php endif; ?>
    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

<div id="cdl-region-modal" class="cdl-modal-overlay">
    <div class="cdl-modal-card" style="max-width: 480px;">
        <div class="cdl-modal-header" style="border-bottom: none; padding-bottom: 0;">
            <div class="cdl-modal-title-group" style="flex-direction: column; align-items: flex-start; gap: 4px;">
                <h3 style="font-size: 20px; font-weight: 700; color: #0f172a; margin: 0;"><?php esc_html_e( 'Select Site Region', 'codela-commerce-toolkit' ); ?></h3>
                <span style="font-size: 13px; color: #64748b;"><?php esc_html_e( 'Determine the most suitable region for your target market.', 'codela-commerce-toolkit' ); ?></span>
            </div>
            <button type="button" id="cdl-region-close" class="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>

        <div class="cdl-modal-body" style="padding-top: 20px;">
            <div class="cdl-region-options-grid">
                <?php foreach ( $region_cards as $region_key => $card ) : ?>
                    <?php $active = (string) $current_region === (string) $region_key; ?>
                    <label class="cdl-region-option <?php echo esc_attr( $active ? 'is-active' : '' ); ?>">
                        <input type="radio" name="region_modal_select" value="<?php echo esc_attr( $region_key ); ?>" <?php checked( $current_region, $region_key ); ?> data-emoji="<?php echo esc_attr( $card['emoji'] ); ?>" data-title="<?php echo esc_attr( $card['title'] ); ?>">

                        <div class="cdl-region-option-content">
                            <span class="emoji"><?php echo esc_html( $card['emoji'] ); ?></span>
                            <div class="cdl-region-text">
                                <strong><?php echo esc_html( $card['title'] ); ?></strong>
                                <span><?php echo esc_html( $card['desc'] ); ?></span>
                            </div>
                        </div>

                        <div class="cdl-region-check">
                            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        </div>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div id="cdl-template-modal" class="cdl-modal-overlay">
    <div class="cdl-modal-card" style="max-width: 500px;">
        <div class="cdl-modal-header" style="border-bottom: none; padding-bottom: 0;">
            <div class="cdl-modal-title-group" style="flex-direction: column; align-items: flex-start; gap: 4px;">
                <h3 style="font-size: 20px; font-weight: 700; color: #0f172a; margin: 0;"><?php esc_html_e( 'Template Management', 'codela-commerce-toolkit' ); ?></h3>
                <span style="font-size: 13px; color: #64748b;"><?php esc_html_e( 'Choose an action to apply to your template fields.', 'codela-commerce-toolkit' ); ?></span>
            </div>
            <button type="button" id="cdl-template-close" class="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <div class="cdl-modal-body" style="padding-top: 16px; display: flex; flex-direction: column; gap: 10px;">

            <div style="display:flex; align-items:center; gap:14px; padding:14px 16px; border-radius:12px; border:1px solid rgba(0,0,0,0.07); background:#f8fafc;">
                <div style="width:38px; height:38px; border-radius:10px; background:var(--accent-soft); color:var(--accent); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                </div>
                <div style="flex:1; min-width:0;">
                    <strong style="display:block; font-size:13px; font-weight:600; margin-bottom:3px;"><?php esc_html_e( 'Fill Missing', 'codela-commerce-toolkit' ); ?></strong>
                    <span style="font-size:12px; color:#64748b; line-height:1.4;"><?php esc_html_e( 'Fills only empty template fields with region defaults. Existing texts are preserved.', 'codela-commerce-toolkit' ); ?></span>
                </div>
                <button type="button" class="codela-preset-action codela-btn cdl-btn-compact" data-mode="fill" data-closes-modal="cdl-template-modal" data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_preset_preview' ) ); ?>" data-confirm="<?php echo esc_attr( __( 'Missing templates will be filled. Do you want to continue?', 'codela-commerce-toolkit' ) ); ?>" style="white-space:nowrap; flex-shrink:0;">
                    <?php esc_html_e( 'Fill', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>

            <div style="display:flex; align-items:center; gap:14px; padding:14px 16px; border-radius:12px; border:1px solid rgba(245,158,11,0.2); background:rgba(245,158,11,0.04);">
                <div style="width:38px; height:38px; border-radius:10px; background:rgba(245,158,11,0.12); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#d97706" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2v6h-6"></path><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path></svg>
                </div>
                <div style="flex:1; min-width:0;">
                    <strong style="display:block; font-size:13px; font-weight:600; margin-bottom:3px;"><?php esc_html_e( 'Load All', 'codela-commerce-toolkit' ); ?></strong>
                    <span style="font-size:12px; color:#64748b; line-height:1.4;"><?php esc_html_e( 'Replaces all template fields with region defaults. Custom texts will be overwritten.', 'codela-commerce-toolkit' ); ?></span>
                </div>
                <button type="button" class="codela-preset-action codela-btn cdl-btn-compact" data-mode="overwrite" data-closes-modal="cdl-template-modal" data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_preset_preview' ) ); ?>" data-confirm="<?php echo esc_attr( __( 'All template fields will be replaced with region defaults. Any custom text may be overwritten. Do you want to continue?', 'codela-commerce-toolkit' ) ); ?>" style="white-space:nowrap; flex-shrink:0;">
                    <?php esc_html_e( 'Load All', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>

            <div style="display:flex; align-items:center; gap:14px; padding:14px 16px; border-radius:12px; border:1px solid rgba(239,68,68,0.15); background:rgba(239,68,68,0.03);">
                <div style="width:38px; height:38px; border-radius:10px; background:rgba(239,68,68,0.1); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#ef4444" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path></svg>
                </div>
                <div style="flex:1; min-width:0;">
                    <strong style="display:block; font-size:13px; font-weight:600; margin-bottom:3px;"><?php esc_html_e( 'Reset', 'codela-commerce-toolkit' ); ?></strong>
                    <span style="font-size:12px; color:#64748b; line-height:1.4;"><?php esc_html_e( 'Clears all template fields. Templates will be empty until filled again.', 'codela-commerce-toolkit' ); ?></span>
                </div>
                <button type="button" class="codela-preset-action cdl-btn-danger-light" data-mode="reset" data-closes-modal="cdl-template-modal" data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_preset_preview' ) ); ?>" data-confirm="<?php echo esc_attr( __( 'Template fields will be cleared. Do you want to continue?', 'codela-commerce-toolkit' ) ); ?>" style="white-space:nowrap; flex-shrink:0;">
                    <?php esc_html_e( 'Reset', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>

        </div>
    </div>
</div>

<div id="cdl-brain-modal" class="cdl-modal-overlay">
    <div class="cdl-modal-card" style="max-width: 500px;">
        <div class="cdl-modal-header" style="border-bottom: none; padding-bottom: 0;">
            <div class="cdl-modal-title-group" style="flex-direction: column; align-items: flex-start; gap: 4px;">
                <h3 style="font-size: 20px; font-weight: 700; color: #0f172a; margin: 0;"><?php esc_html_e( 'Brain Assistance', 'codela-commerce-toolkit' ); ?></h3>
                <span style="font-size: 13px; color: #64748b;"><?php esc_html_e( 'Decide how much Codela Brain helps and which alerts it emails you.', 'codela-commerce-toolkit' ); ?></span>
            </div>
            <button type="button" id="cdl-brain-close" class="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <div class="cdl-modal-body" style="padding-top: 16px; display: flex; flex-direction: column; gap: 10px;">

            <div style="display:flex; align-items:center; gap:14px; padding:14px 16px; border-radius:12px; border:1px solid rgba(0,0,0,0.07); background:#f8fafc;">
                <div style="flex:1; min-width:0;">
                    <strong style="display:block; font-size:13px; font-weight:600; margin-bottom:3px;"><?php esc_html_e( 'Safe technical fixes', 'codela-commerce-toolkit' ); ?></strong>
                    <span style="font-size:12px; color:#64748b; line-height:1.4;"><?php esc_html_e( 'Allow Brain to apply safe fixes automatically. When off, Brain only detects and recommends.', 'codela-commerce-toolkit' ); ?></span>
                </div>
                <label class="codela-switch" title="<?php esc_attr_e( 'Safe technical fixes', 'codela-commerce-toolkit' ); ?>" style="flex-shrink:0;">
                    <input type="checkbox" id="cdl-brain-autonomy-toggle" <?php checked( $brain_autonomy_enabled ); ?>>
                    <span class="codela-slider"></span>
                </label>
            </div>

            <div style="display:flex; align-items:center; gap:14px; padding:14px 16px; border-radius:12px; border:1px solid rgba(0,0,0,0.07); background:#f8fafc;">
                <div style="flex:1; min-width:0;">
                    <strong style="display:block; font-size:13px; font-weight:600; margin-bottom:3px;"><?php esc_html_e( 'Email me about issues', 'codela-commerce-toolkit' ); ?></strong>
                    <span style="font-size:12px; color:#64748b; line-height:1.4;"><?php esc_html_e( 'Brain emails the store admin once per issue and will not remind you again until the module recovers.', 'codela-commerce-toolkit' ); ?></span>
                </div>
                <label class="codela-switch" title="<?php esc_attr_e( 'Email me about issues', 'codela-commerce-toolkit' ); ?>" style="flex-shrink:0;">
                    <input type="checkbox" id="cdl-brain-email-toggle" <?php checked( $brain_email_enabled ); ?>>
                    <span class="codela-slider"></span>
                </label>
            </div>

            <div id="cdl-brain-severity-wrap" style="padding:14px 16px; border-radius:12px; border:1px solid rgba(0,0,0,0.07); background:#f8fafc;<?php echo esc_attr( $brain_email_enabled ? '' : 'opacity:0.5; pointer-events:none;' ); ?>">
                <strong style="display:block; font-size:13px; font-weight:600; margin-bottom:8px;"><?php esc_html_e( 'When should Brain email you?', 'codela-commerce-toolkit' ); ?></strong>
                <label style="display:flex; align-items:center; gap:9px; padding:6px 0; font-size:13px; color:#0f172a; cursor:pointer;">
                    <input type="radio" name="cdl_brain_min_severity" value="warning" <?php checked( $brain_email_min, 'warning' ); ?>>
                    <span><?php esc_html_e( 'Warnings and critical issues', 'codela-commerce-toolkit' ); ?></span>
                </label>
                <label style="display:flex; align-items:center; gap:9px; padding:6px 0; font-size:13px; color:#0f172a; cursor:pointer;">
                    <input type="radio" name="cdl_brain_min_severity" value="critical" <?php checked( $brain_email_min, 'critical' ); ?>>
                    <span><?php esc_html_e( 'Only critical issues', 'codela-commerce-toolkit' ); ?></span>
                </label>
            </div>

        </div>
    </div>
</div>

<?php codela_enqueue_inline_script( 'codela-inline-script-67e6d6bb03', codela_capture_output( static function() { ?>document.addEventListener('DOMContentLoaded', function() {
    var themeRadios = document.querySelectorAll('input[name="appearance_mode"]');
    var themeSaveTimer = null;
    themeRadios.forEach(function(radio) {
        radio.addEventListener('change', function() {
            var mode = radio.value === 'dark' ? 'dark' : 'light';
            document.documentElement.classList.toggle('codela-theme-dark', mode === 'dark');
            document.documentElement.classList.toggle('codela-theme-light', mode === 'light');
            if (document.body) {
                document.body.classList.toggle('codela-theme-dark', mode === 'dark');
                document.body.classList.toggle('codela-theme-light', mode === 'light');
            }

            if (typeof codelaAdmin === 'undefined' || !codelaAdmin.ajaxUrl || !codelaAdmin.nonce) {
                return;
            }

            window.clearTimeout(themeSaveTimer);
            themeSaveTimer = window.setTimeout(function() {
                var data = new FormData();
                data.append('action', 'codela_save_appearance_mode');
                data.append('nonce', codelaAdmin.nonce);
                data.append('mode', mode);
                fetch(codelaAdmin.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: data
                }).catch(function(){});
            }, 120);
        });
    });

    var regionModal = document.getElementById('cdl-region-modal');
    var openBtn = document.getElementById('cdl-open-region-modal');
    var closeBtn = document.getElementById('cdl-region-close');
    var displayText = document.getElementById('cdl-selected-region-text');
    var hiddenRegionInput = document.getElementById('cdl-hidden-region');

    if (regionModal && openBtn) {
        document.body.appendChild(regionModal);

        openBtn.addEventListener('click', function(e) {
            e.preventDefault(); 
            regionModal.style.display = 'flex';
            void regionModal.offsetWidth; 
            regionModal.classList.add('is-open');
        });

        function closeRegionModal() {
            regionModal.classList.remove('is-open');
            setTimeout(function() { regionModal.style.display = 'none'; }, 250);
        }
        if (closeBtn) closeBtn.addEventListener('click', closeRegionModal);
        
        regionModal.addEventListener('click', function(e) {
            if (e.target === regionModal) closeRegionModal();
        });

        var radioInputs = regionModal.querySelectorAll('input[name="region_modal_select"]');
        radioInputs.forEach(function(radio) {
            radio.addEventListener('change', function() {
                regionModal.querySelectorAll('.cdl-region-option').forEach(function(opt) {
                    opt.classList.remove('is-active');
                });

                if (this.checked) {
                    this.closest('.cdl-region-option').classList.add('is-active');

                    var emoji = this.getAttribute('data-emoji');
                    var title = this.getAttribute('data-title');
                    if (displayText) displayText.textContent = emoji + ' ' + title;

                    if (hiddenRegionInput) hiddenRegionInput.value = this.value;

                    setTimeout(function() {
                        closeRegionModal();
                    }, 350);
                }
            });
        });
    }

    var templateModal  = document.getElementById('cdl-template-modal');
    var openTplBtn     = document.getElementById('cdl-open-template-modal');
    var closeTplBtn    = document.getElementById('cdl-template-close');

    if (templateModal && openTplBtn) {
        document.body.appendChild(templateModal);

        openTplBtn.addEventListener('click', function(e) {
            e.preventDefault();
            templateModal.style.display = 'flex';
            void templateModal.offsetWidth;
            templateModal.classList.add('is-open');
        });

        function closeTemplateModal() {
            templateModal.classList.remove('is-open');
            setTimeout(function() { templateModal.style.display = 'none'; }, 250);
        }
        if (closeTplBtn) closeTplBtn.addEventListener('click', closeTemplateModal);
        templateModal.addEventListener('click', function(e) {
            if (e.target === templateModal) closeTemplateModal();
        });
    }

    function postBrainInlineAction(task, payload) {
        if (typeof codelaAdmin === 'undefined' || !codelaAdmin.ajaxUrl || !codelaAdmin.nonce) {
            return Promise.resolve(null);
        }

        var data = new FormData();
        data.append('action', 'codela_brain_inline_action');
        data.append('nonce', codelaAdmin.nonce);
        data.append('task', task);
        data.append('payload', JSON.stringify(payload || {}));

        return fetch(codelaAdmin.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: data
        }).then(function(response) {
            return response.json();
        }).catch(function() {
            return null;
        });
    }

    var brainModal         = document.getElementById('cdl-brain-modal');
    var brainOpenBtn       = document.getElementById('cdl-open-brain-modal');
    var brainCloseBtn      = document.getElementById('cdl-brain-close');
    var brainAutonomyToggle = document.getElementById('cdl-brain-autonomy-toggle');
    var brainAutonomyHidden = document.getElementById('cdl-hidden-brain-autonomy');
    var brainEmailToggle   = document.getElementById('cdl-brain-email-toggle');
    var brainSeverityWrap  = document.getElementById('cdl-brain-severity-wrap');
    var brainSummaryText   = document.getElementById('cdl-brain-summary-text');
    var brainSeverityRadios = document.querySelectorAll('input[name="cdl_brain_min_severity"]');

    function brainSelectedSeverity() {
        for (var i = 0; i < brainSeverityRadios.length; i++) {
            if (brainSeverityRadios[i].checked) return brainSeverityRadios[i].value;
        }
        return 'warning';
    }

    function updateBrainSummary() {
        if (!brainSummaryText) return;
        var active = (brainAutonomyToggle && brainAutonomyToggle.checked)
            || (brainEmailToggle && brainEmailToggle.checked);
        brainSummaryText.textContent = active
            ? '<?php echo esc_js( __( 'Active', 'codela-commerce-toolkit' ) ); ?>'
            : '<?php echo esc_js( __( 'Inactive', 'codela-commerce-toolkit' ) ); ?>';
    }

    function refreshBrainSeverityState() {
        if (!brainSeverityWrap) return;
        var on = brainEmailToggle && brainEmailToggle.checked;
        brainSeverityWrap.style.opacity = on ? '' : '0.5';
        brainSeverityWrap.style.pointerEvents = on ? '' : 'none';
    }

    function saveBrainEmailPreferences() {
        postBrainInlineAction('brain_set_email_preferences', {
            enabled: !!(brainEmailToggle && brainEmailToggle.checked),
            min_severity: brainSelectedSeverity()
        });
    }

    if (brainModal && brainOpenBtn) {
        document.body.appendChild(brainModal);

        brainOpenBtn.addEventListener('click', function(e) {
            e.preventDefault();
            brainModal.style.display = 'flex';
            void brainModal.offsetWidth;
            brainModal.classList.add('is-open');
        });

        function closeBrainModal() {
            brainModal.classList.remove('is-open');
            setTimeout(function() { brainModal.style.display = 'none'; }, 250);
        }
        if (brainCloseBtn) brainCloseBtn.addEventListener('click', closeBrainModal);
        brainModal.addEventListener('click', function(e) {
            if (e.target === brainModal) closeBrainModal();
        });
    }

    if (brainAutonomyToggle) {
        brainAutonomyToggle.addEventListener('change', function() {
            var enabled = brainAutonomyToggle.checked;
            if (brainAutonomyHidden) brainAutonomyHidden.value = enabled ? '1' : '0';
            updateBrainSummary();
            postBrainInlineAction('brain_set_global_autonomy', { enabled: enabled });
        });
    }

    if (brainEmailToggle) {
        brainEmailToggle.addEventListener('change', function() {
            refreshBrainSeverityState();
            updateBrainSummary();
            saveBrainEmailPreferences();
        });
    }

    brainSeverityRadios.forEach(function(radio) {
        radio.addEventListener('change', function() {
            updateBrainSummary();
            saveBrainEmailPreferences();
        });
    });

    refreshBrainSeverityState();
    updateBrainSummary();


    var presetBox = document.getElementById('codela-preset-result');
    var presetStatus = document.getElementById('codela-preset-status');
    var presetPercent = document.getElementById('codela-preset-percent');
    var presetProgress = document.getElementById('codela-preset-progress');
    var presetSummary = document.getElementById('codela-preset-summary');
    var presetLog = document.getElementById('codela-preset-log');
    var presetButtons = Array.prototype.slice.call(document.querySelectorAll('.codela-preset-action'));

    function codelaSetPresetUi(state) {
        if (!presetBox) return;
        var resultWrap = document.getElementById('cdl-template-result-wrap');
        if (resultWrap) resultWrap.classList.remove('cdl-hidden');
        if (presetStatus) presetStatus.textContent = state.status || '';
        if (presetPercent) presetPercent.textContent = state.percent || '0%';
        if (presetSummary) presetSummary.textContent = state.summary || '';
        if (presetProgress) presetProgress.style.width = state.bar || '0%';
        presetBox.style.background = state.error ? 'rgba(255,59,48,0.06)' : 'rgba(248,250,252,0.8)';
        presetBox.style.borderColor = state.error ? 'rgba(255,59,48,0.2)' : 'rgba(148,163,184,0.18)';
    }

    function codelaAppendPresetLog(text, ok) {
        if (!presetLog) return;
        var chip = document.createElement('span');
        chip.style.display = 'inline-flex';
        chip.style.alignItems = 'center';
        chip.style.gap = '4px';
        chip.style.padding = '3px 9px';
        chip.style.borderRadius = '999px';
        chip.style.fontSize = '11.5px';
        chip.style.fontWeight = '500';
        chip.style.lineHeight = '1.4';
        chip.style.background = ok ? 'rgba(52,199,89,0.12)' : 'rgba(255,59,48,0.10)';
        chip.style.color = ok ? '#166534' : '#991b1b';
        chip.style.border = ok ? '1px solid rgba(52,199,89,0.25)' : '1px solid rgba(255,59,48,0.25)';
        chip.textContent = (ok ? '✓ ' : '✗ ') + text;
        presetLog.appendChild(chip);
    }

    function codelaDisablePresetButtons(disabled) {
        presetButtons.forEach(function(button){ button.disabled = disabled; });
    }

    function codelaPostPreset(data) {
        var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var timeoutId = window.setTimeout(function() {
            if (controller) controller.abort();
        }, 20000);

        return fetch(ajaxurl, {
            method: 'POST',
            credentials: 'same-origin',
            body: data,
            signal: controller ? controller.signal : undefined
        }).then(function(response) {
            window.clearTimeout(timeoutId);
            return response.text().then(function(text) {
                var payload;
                try {
                    payload = JSON.parse(text);
                } catch (error) {
                    throw new Error('The server returned an invalid response.');
                }
                if (!response.ok) {
                    throw new Error((payload.data && payload.data.message) ? payload.data.message : 'The request failed.');
                }
                return payload;
            });
        }, function(error) {
            window.clearTimeout(timeoutId);
            if (error && error.name === 'AbortError') {
                throw new Error('The operation timed out. Only active modules are processed; please try again.');
            }
            throw error;
        });
    }

    presetButtons.forEach(function(btn){
        btn.addEventListener('click', function(){
            var closesModalId = btn.getAttribute('data-closes-modal');
            if (closesModalId) {
                var modalToClose = document.getElementById(closesModalId);
                if (modalToClose) {
                    modalToClose.classList.remove('is-open');
                    setTimeout(function(){ modalToClose.style.display = 'none'; }, 250);
                }
            }

            var mode = btn.dataset.mode || 'fill';
            var nonce = btn.dataset.nonce || '';
            var confirmMsg = btn.dataset.confirm || '';

            codelaDisablePresetButtons(true);
            if (presetLog) presetLog.innerHTML = '';
            codelaSetPresetUi({
                status: mode === 'reset' ? 'Preparing reset plan...' : 'Scanning for missing fields...',
                percent: '0%',
                bar: '0%',
                summary: 'Running pre-analysis.'
            });

            var previewData = new FormData();
            previewData.append('action', 'codela_preset_preview');
            previewData.append('_wpnonce', nonce);
            previewData.append('mode', mode);

            var selectedRegion = document.getElementById('cdl-hidden-region');
            if (selectedRegion) {
                previewData.append('selected_region', selectedRegion.value);
            }

            codelaPostPreset(previewData).then(function(preview){
                if (!preview.success) {
                    codelaSetPresetUi({ status:'Error', percent:'0%', bar:'0%', summary:(preview.data && preview.data.message) ? preview.data.message : 'Could not start the operation.', error:true });
                    codelaDisablePresetButtons(false);
                    return;
                }

                if (preview.data && preview.data.empty) {
                    codelaSetPresetUi({ status:'OK', percent:'100%', bar:'100%', summary:preview.data.message || 'No fields to process.' });
                    codelaDisablePresetButtons(false);
                    return;
                }

                var labels = (preview.data.labels || []).slice(0, 6).join(', ');
                var confirmationText = (confirmMsg ? confirmMsg + '\n\n' : '') + (preview.data.message || '') + (labels ? '\n\nSections to process: ' + labels : '');
                if (!window.confirm(confirmationText)) {
                    codelaSetPresetUi({ status:'Cancelled', percent:'0%', bar:'0%', summary:'Operation cancelled by user.' });
                    codelaDisablePresetButtons(false);
                    return;
                }

                var total = Number(preview.data.total_steps || 0);
                var done = 0;
                var verifiedAll = true;

                function runStep(index) {
                    var stepData = new FormData();
                    stepData.append('action', 'codela_preset_execute_step');
                    stepData.append('_wpnonce', nonce);
                    stepData.append('token', preview.data.token || '');
                    stepData.append('step', String(index));
                    if (selectedRegion) {
                        stepData.append('selected_region', selectedRegion.value);
                    }

                    codelaSetPresetUi({
                        status: 'Processing...',
                        percent: Math.round((done / total) * 100) + '%',
                        bar: ((done / total) * 100) + '%',
                        summary: (preview.data.message || '') + ' Now: ' + (preview.data.labels[index] || ('Step ' + (index + 1)))
                    });

                    codelaPostPreset(stepData).then(function(res){
                        if (!res || !res.success) {
                            var failedLabel = (preview.data.labels && preview.data.labels[index])
                                ? preview.data.labels[index]
                                : ('Step ' + (index + 1));
                            failedLabel = failedLabel.replace(/\s*\(\d+\)\s*$/, '');
                            codelaAppendPresetLog(failedLabel, false);
                            codelaSetPresetUi({
                                status: 'Error',
                                percent: Math.round((done / total) * 100) + '%',
                                bar: ((done / total) * 100) + '%',
                                summary: (res && res.data && res.data.message)
                                    ? res.data.message
                                    : 'Operation was interrupted.',
                                error: true
                            });
                            codelaDisablePresetButtons(false);
                            return;
                        }

                        done += 1;
                        var percent = Math.round((done / total) * 100);
                        var ok = !!(res.data && res.data.verified);
                        if (!ok) verifiedAll = false;
                        var chipLabel = (preview.data.labels && preview.data.labels[index]) ? preview.data.labels[index] : ('Step ' + done);
                        chipLabel = chipLabel.replace(/\s*\(\d+\)\s*$/, '');
                        codelaAppendPresetLog(chipLabel, ok);
                        var isDone = done >= total;
                        codelaSetPresetUi({
                            status: isDone ? (verifiedAll ? 'Completed' : 'Review needed') : 'Processing...',
                            percent: percent + '%',
                            bar: percent + '%',
                            summary: isDone
                                ? (verifiedAll ? 'All fields loaded successfully.' : 'Completed — some steps had issues.')
                                : (done + ' / ' + total),
                            error: !verifiedAll && isDone
                        });

                        if (!isDone) {
                            runStep(index + 1);
                        } else {
                            codelaDisablePresetButtons(false);
                            if (mode === 'overwrite' && verifiedAll) {
                                setTimeout(function() {
                                    var url = new URL(window.location.href);
                                    url.searchParams.delete('region-changed');
                                    window.location.href = url.toString();
                                }, 1200);
                            }
                        }
                    }).catch(function(error){
                        verifiedAll = false;
                        codelaAppendPresetLog('Connection error', false);
                        codelaSetPresetUi({ status:'Error', percent:'0%', bar:'0%', summary:(error && error.message) ? error.message : 'Operation was interrupted.', error:true });
                        codelaDisablePresetButtons(false);
                    });
                }

                runStep(0);
            }).catch(function(error){
                codelaSetPresetUi({ status:'Error', percent:'0%', bar:'0%', summary:(error && error.message) ? error.message : 'Could not communicate with the server.', error:true });
                codelaDisablePresetButtons(false);
            });
        });
    });
});<?php } )  ); ?>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>

