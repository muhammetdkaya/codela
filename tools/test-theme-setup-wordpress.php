<?php
/** Actual WP/Woo records and native Theme_Upgrader, inside an isolated test site. */
function setup_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
wp_set_current_user(1);$source=rtrim(getenv('SF_SOURCE_DIR'),'/');
setup_check(is_dir($source.'/demos/ev-dekorasyon/1.0.0'),'Exact demo assets required');
require_once ABSPATH.'wp-admin/includes/nav-menu.php';require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';
$manifest=json_decode(file_get_contents($source.'/dist/manifest.json'),true);$bad_image=true;$bad_package=false;
add_filter('pre_http_request',static function($pre,$args,$url)use($source,$manifest,&$bad_image,&$bad_package){
 if(str_starts_with($url,CODELA_DEMO_IMAGES)){if($bad_image)return new WP_Error('fixture_timeout','Fixture timeout');$bytes=file_get_contents($source.'/demos/ev-dekorasyon/1.0.0/'.basename($url));}
 elseif(CODELA_THEME_RELEASE_URL===$url)$bytes=wp_json_encode($manifest);
 elseif($manifest['package']===$url)$bytes=$bad_package?'corrupt-package':file_get_contents($source.'/dist/'.basename($url));
 elseif(str_contains($url,'api.wordpress.org/themes/update-check'))$bytes=wp_json_encode(['themes'=>[],'no_update'=>[],'translations'=>[]]);
 elseif(str_contains($url,'api.wordpress.org/core/version-check'))$bytes=wp_json_encode(['offers'=>[]]);
 elseif(str_contains($url,'api.wordpress.org/plugins/update-check'))$bytes=wp_json_encode(['plugins'=>[],'no_update'=>[],'translations'=>[]]);
 else return $pre;
 if(!empty($args['stream'])){file_put_contents($args['filename'],$bytes);$bytes='';}
 return ['headers'=>[],'body'=>$bytes,'response'=>['code'=>200,'message'=>'OK'],'cookies'=>[]];
},10,3);
$original=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Merchant page','post_content'=>'KEEP THIS CONTENT']);
$original_menu=wp_create_nav_menu('Merchant menu');set_theme_mod('nav_menu_locations',['primary'=>$original_menu]);update_option('show_on_front','page');update_option('page_on_front',$original);
$product=new WC_Product_Simple();$product->set_name('Merchant product');$product->set_regular_price('987');$product->set_status('publish');$existing_id=$product->save();
// Force missing cart/checkout pages so activation defaults cannot mask a broken installer.
foreach(['cart','checkout'] as $role){$old=wc_get_page_id($role);if($old>0)wp_trash_post($old);delete_option('woocommerce_'.$role.'_page_id');}
$before=['currency'=>get_option('woocommerce_currency'),'tax'=>get_option('woocommerce_calc_taxes'),'users'=>count_users()['total_users']];
$failed=codela_theme_demo_step(false);setup_check($failed['completed']===0&&$failed['error'],'Media failure stays resumable');
setup_check(0===count(get_posts(['post_type'=>'attachment','meta_key'=>'_codela_demo_key','numberposts'=>-1])),'Failed download adds no media');
$bad_image=false;$first=codela_theme_demo_step(false);setup_check(1===$first['completed'],'Retry continues same job');
$lease=codela_theme_demo_lock();$blocked=false;try{codela_theme_demo_step(false);}catch(RuntimeException $e){$blocked=true;}finally{codela_theme_demo_unlock($lease);}setup_check($blocked,'Concurrent imports excluded');
for($i=0;$i<60;++$i){$result=codela_theme_demo_step(false);setup_check(!$result['error'],'Demo: '.$result['error']);if($result['done'])break;}
setup_check($result['done'],'Demo completes');$state=get_option(CODELA_DEMO_STATE);
foreach($state['page'] as $id){
    setup_check('draft'===get_post_status($id)&&'commerce'===get_post_meta($id,'_codela_preset_suspended',true),'Install-only Commerce pages never become public');
}

setup_check(has_block('woocommerce/filled-cart-block',get_post_field('post_content',$state['woo']['cart'])),'Complete native cart block template');
setup_check(has_block('woocommerce/checkout-fields-block',get_post_field('post_content',$state['woo']['checkout'])),'Complete native checkout block template');
setup_check(count($state['media'])===10&&count($state['product'])===10&&count($state['page'])===3,'All promised records');
foreach($state['media'] as $id){$meta=wp_get_attachment_metadata($id);setup_check(!empty($meta['sizes']),'Native responsive image sizes');}
$variable=wc_get_product($state['product']['terra-vazo']);setup_check($variable->is_type('variable')&&count($variable->get_children())===2,'Native variable product');setup_check(count($variable->get_available_variations())===2,'Purchasable variations');
setup_check(get_option('page_on_front')==$original&&get_theme_mod('nav_menu_locations')['primary']==$original_menu,'Unchecked assignments unchanged');
setup_check(get_post_field('post_content',$original)==='KEEP THIS CONTENT'&&wc_get_product($existing_id)->get_regular_price()==='987','Merchant content preserved');
setup_check(get_option('woocommerce_currency')===$before['currency']&&get_option('woocommerce_calc_taxes')===$before['tax']&&count_users()['total_users']===$before['users'],'Currency, taxes and users preserved');
$counts=[wp_count_posts('product')->publish,wp_count_posts('attachment')->inherit,count(wp_get_nav_menu_items($state['menu']['main']))];$again=codela_theme_demo_step(true);setup_check($again['done'],'Completed start is no-op');
setup_check($counts===[wp_count_posts('product')->publish,wp_count_posts('attachment')->inherit,count(wp_get_nav_menu_items($state['menu']['main']))],'No duplicates');
wp_update_post(['ID'=>$state['page']['about'],'post_title'=>'Merchant edited About']);setup_check(codela_theme_demo_page('about',$state)===$state['page']['about']&&get_the_title($state['page']['about'])==='Merchant edited About','Completed demo record keeps edits');
$state['configure']=true;codela_theme_demo_configure($state);setup_check(get_option('page_on_front')==$state['page']['home']&&get_theme_mod('nav_menu_locations')['primary']==$state['menu']['main'],'Explicit assignment uses native records');
setup_check(str_contains(codela_sf_menu(),'Merchant edited About'),'Frontend uses assigned WP menu');
foreach($state['page'] as $id){
    setup_check('publish'===get_post_status($id)&&''===get_post_meta($id,'_codela_preset_suspended',true),'Verified assignment publishes original Commerce IDs');
}

update_option('blogname','Native Site Name');update_option('codela_theme_settings',['brand'=>'FORBIDDEN BRAND','menu_id'=>$original_menu,'footer_text'=>'Keep note','accent_color'=>'#123456']);
setup_check(str_contains(codela_sf_footer(),'Native Site Name')&&!str_contains(codela_sf_footer(),'FORBIDDEN BRAND'),'Native site identity');setup_check(str_contains(codela_sf_menu(),'Merchant edited About'),'Old menu option cannot override native location');\Codela\Includes\StoreAppearance::save_settings(['accent_color'=>'#123456']);setup_check(\Codela\Includes\StoreAppearance::get_accent_color()==='#123456','One accent from Vitrin');
setup_check(codela_theme_save_appearance(['accent_color'=>'#456789','corner_style'=>'round','font_style'=>'theme','mobile_dock_enabled'=>'0','product_gallery_thumbnails'=>'1','footer_text'=>'Keep note']),'Actual schema saves');setup_check(!isset(codela_theme_settings()['brand'],codela_theme_settings()['menu_id']),'Retired fields removed');
$style_path=get_theme_root().'/codela-storefront/style.css';$style=file_get_contents($style_path);file_put_contents($style_path,str_replace('Version: '.$manifest['version'],'Version: 0.1.141',$style));wp_clean_themes_cache();delete_site_transient('codela_storefront_release');
wp_update_themes();$updates=get_site_transient('update_themes');setup_check(isset($updates->response['codela-storefront'])&&$updates->response['codela-storefront']['new_version']===$manifest['version'],'Native WP notification');
$bad_package=true;$skin=new WP_Ajax_Upgrader_Skin();$upgrader=new Theme_Upgrader($skin);$failed_upgrade=$upgrader->upgrade('codela-storefront');setup_check(in_array('codela_theme_checksum',$skin->get_errors()->get_error_codes(),true),'Corrupt package rejected with a dedicated checksum error');wp_clean_themes_cache();setup_check(wp_get_theme('codela-storefront')->get('Version')==='0.1.141','Corrupt package keeps installed theme');
$bad_package=false;$settings=codela_theme_settings();$layout=get_post_meta($state['page']['home'],CODELA_LAYOUT_META,true);wp_update_themes();$skin=new WP_Ajax_Upgrader_Skin();$upgrader=new Theme_Upgrader($skin);$upgraded=$upgrader->upgrade('codela-storefront');setup_check(true===$upgraded,'Native upgrade succeeded: '.wp_json_encode($skin->get_errors()));wp_clean_themes_cache();setup_check(wp_get_theme('codela-storefront')->get('Version')===$manifest['version'],'Installed version changed');setup_check(codela_theme_settings()===$settings&&get_post_meta($state['page']['home'],CODELA_LAYOUT_META,true)===$layout,'Demo → customization → upgrade preserves data');
setup_check(!is_file(ABSPATH.'.maintenance'),'Native updater leaves maintenance mode');
// The agency starter is a separate idempotent preset, not a permanent site mode.
$before_agency_home=get_option('page_on_front');$before_agency_menu=get_theme_mod('nav_menu_locations')['primary'];
$agency_start=codela_agency_demo_step(false);setup_check(!$agency_start['error'],'Agency starter first step: '.$agency_start['error']);
for($i=0;$i<12;++$i){$agency_result=codela_agency_demo_step(false);setup_check(!$agency_result['error'],'Agency starter: '.$agency_result['error']);if($agency_result['done'])break;}
setup_check($agency_result['done'],'Agency demo completes');$agency_state=get_option(CODELA_AGENCY_DEMO_STATE);
foreach($agency_state['pages'] as $id){
    setup_check('draft'===get_post_status($id)&&'agency'===get_post_meta($id,'_codela_preset_suspended',true),'Install-only Agency pages never become public');
}

setup_check(count($agency_state['pages'])===4,'Four editable agency pages created');
$agency_home_layout=get_post_meta($agency_state['pages']['home'],CODELA_LAYOUT_META,true);
setup_check(!is_wp_error(codela_sections_validate_meta($agency_home_layout))&&str_contains($agency_home_layout,'agency-scroll')&&str_contains($agency_home_layout,'agency-services')&&str_contains($agency_home_layout,'agency-process'),'Agency homepage contains the editable hero, services carousel and process');
$minimal_block = ( parse_blocks( $agency_home_layout )[0]['innerBlocks'] ?? [] )[0] ?? [];
setup_check( ( $minimal_block['attrs']['data']['items'] ?? null ) === [] &&
    str_contains( $minimal_block['attrs']['data']['title'] ?? '', 'Markanıza özel' ),
    'Minimal welcome stores only editable headline and lead; no obsolete 3D content rows.' );
setup_check(get_option('page_on_front')==$before_agency_home&&get_theme_mod('nav_menu_locations')['primary']==$before_agency_menu,'Agency starter without assignment preserves the existing shop');

foreach ( [ 'hizmetler' => 'agency-services', 'iletisim' => 'agency-contact' ] as $slug => $pattern ) {
    $page_id = $agency_state['pages'][$slug];
    setup_check( has_block( 'core/pattern', get_post( $page_id ) ), 'New Agency ' . $slug . ' page contains a native pattern block' );
    setup_check( str_contains( get_post_field( 'post_content', $page_id ), 'codela-storefront/' . $pattern ), 'Agency ' . $slug . ' uses complete theme pattern' );
    setup_check( '' === get_post_meta( $page_id, CODELA_LAYOUT_META, true ), 'Native Agency pattern does not carry duplicate demo layout' );
}
$about_id = (int) $agency_state['pages']['hakkimizda'];
$about_layout = get_post_meta( $about_id, CODELA_LAYOUT_META, true );
setup_check( '' === trim( get_post_field( 'post_content', $about_id ) )
    && str_contains( $about_layout, 'codela/section-agency-about' )
    && 1 === substr_count( $about_layout, 'codela/section-agency-about' ),
    'New Agency About page is one editable compact section, no old pattern or duplicate content' );
$about_children = parse_blocks( $about_layout )[0]['innerBlocks'];
setup_check( count( $about_children ) === 1
    && count( $about_children[0]['attrs']['data']['items'] ) === 3,
    'Three principles repeat inside one About component' );

setup_check(codela_theme_preset_is_active('commerce')&&!codela_theme_preset_is_active('agency'),'Shop is initially selected');
$activated_agency=codela_theme_preset_activate('agency');
setup_check($activated_agency['preset']==='agency'&&codela_theme_preset_is_active('agency')&&!codela_theme_preset_is_active('commerce'),'Installed Agency can become the homepage in one step');
setup_check((int)get_theme_mod('nav_menu_locations')['primary']===(int)$agency_state['menu'],'Agency activation assigns its WordPress menu');
foreach($state['page'] as $owned_id){
    setup_check('draft'===get_post_status($owned_id)&&'commerce'===get_post_meta($owned_id,'_codela_preset_suspended',true),'Inactive owned Commerce pages are suspended');
}
foreach($state['woo'] as $woo_id){setup_check('publish'===get_post_status($woo_id),'Native Woo page stays published');}
setup_check('publish'===get_post_status($original),'Unowned merchant page stays published');

// Check the safe migration before exercising earlier historic upgrades.
$old_content_root = parse_blocks( $agency_home_layout )[0];
$old_content_root['innerBlocks'][1] = codela_agency_demo_section( 'agency-services', 'agency-starter-services',
    'Fikirden yayına, yanınızdayız.',
    'İhtiyacınıza göre tasarlanan, kullanımı kolay ve hızlı dijital çözümler.',
    [ [ 'Kurumsal Web & Redesign', 'Markanıza özel, mobil öncelikli WordPress arayüzleri.' ],
      [ 'Elementor & Özel Widget', 'Figma tasarımını hassas ve kolay yönetilebilir bileşenlere dönüştürürüz.' ],
      [ 'WooCommerce & E-Ticaret', 'Ödeme, kargo ve dönüşüm akışlarıyla eksiksiz mağazalar.' ],
      [ 'Özel Eklenti & API', 'ERP/CRM entegrasyonları ve işinize özel WordPress çözümleri.' ] ] );
$old_content_root['innerBlocks'][2] = codela_agency_demo_section( 'agency-process', 'agency-starter-process',
    'Birlikte nasıl çalışıyoruz?',
    'Keşiften yayına kadar şeffaf ve ölçülebilir bir iş akışı.',
    [ [ 'Analiz, UX ve Altyapı', 'Hedefleri, içerik mimarisini ve doğru teknolojiyi belirleriz.' ],
      [ 'Tasarım ve Geliştirme', 'Özel arayüz, Elementor bileşenleri ve entegrasyonları geliştiririz.' ],
      [ 'Test, Yayın ve Destek', 'Performans, mobil ve güvenlik kontrolleri sonrasında yayına alırız.' ] ] );
$old_content = serialize_block( $old_content_root );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $old_content ) );
setup_check( codela_agency_demo_upgrade_home_content_v1()
    && get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true ) === $agency_home_layout,
    'Pristine editable services and process migrate to approved copy' );
setup_check( get_post_meta( $agency_state['pages']['home'], '_codela_agency_content_backup_v1', true )['layout'] === $old_content
    && ! codela_agency_demo_upgrade_home_content_v1(), 'Copy migration keeps an exact backup and is idempotent' );

$bento_content_root = parse_blocks( $agency_home_layout )[0];
$bento_content_root['innerBlocks'][1] = codela_agency_demo_section(
    'agency-bento', 'agency-starter-bento', 'Uzmanlık Alanları', '', [
      [ 'Web Tasarım', 'Kurumsal · Arayüz · Dönüşüm' ],
      [ 'E-Ticaret', 'Satış · Akış' ],
      [ 'Özel Yazılım', 'Ölçek · API' ],
      [ 'Optimizasyon / Destek', 'Hız · Güvenlik · Sürekli bakım' ],
    ] );
$bento_old_content = serialize_block( $bento_content_root );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $bento_old_content ) );
setup_check( codela_agency_demo_upgrade_bento_copy_v1(), 'Original Bento editorial tags are updated' );
$bento_new_content = get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true );
setup_check( str_contains( $bento_new_content, 'WooCommerce · POS · Kargo' )
    && get_post_meta( $agency_state['pages']['home'], '_codela_agency_bento_copy_backup_v1', true )['layout'] === $bento_old_content
    && ! codela_agency_demo_upgrade_bento_copy_v1(),
    'Original Bento values backup, migrate and cannot overwrite twice' );
// The active installed MONA homepage uses Studio + Bento, not the older
// agency-scroll/services demo. Verify field-level updates and custom copy.
$live_root = parse_blocks( $agency_home_layout )[0];
$live_root['innerBlocks'][0] = codela_agency_demo_section( 'agency-studio', 'agency-starter-studio',
    'Markanız için dijitalin ötesinde.', 'Web tasarım, e-ticaret ve özel yazılım çözümleri.' );
$live_root['innerBlocks'][1] = codela_agency_demo_section( 'agency-bento', 'agency-starter-bento',
    'Uzmanlık Alanları', '', [
      [ 'Web Tasarım', 'Kurumsal · Arayüz · Dönüşüm' ],
      [ 'E-Ticaret', 'Satış · Akış' ],
      [ 'Özel Yazılım', 'Ölçek · API' ],
      [ 'Optimizasyon / Destek', 'Hız · Güvenlik · Sürekli bakım' ],
    ] );
$live_root['innerBlocks'][2] = codela_agency_demo_section( 'agency-process', 'agency-starter-process',
    'Birlikte nasıl çalışıyoruz?', 'Keşiften yayına kadar şeffaf ve ölçülebilir bir iş akışı.', [
      [ 'Analiz, UX ve Altyapı', 'Hedefleri, içerik mimarisini ve doğru teknolojiyi belirleriz.' ],
      [ 'Tasarım ve Geliştirme', 'İş sahibinin özel üretim açıklaması.' ],
      [ 'Test, Yayın ve Destek', 'Performans, mobil ve güvenlik kontrolleri sonrasında yayına alırız.' ],
    ] );
$live_old = serialize_block( $live_root );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $live_old ) );
setup_check( codela_agency_demo_upgrade_live_studio_bento_v1(), 'Active MONA content migrates independently of old section types' );
$live_new = get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true );
setup_check( str_contains( $live_new, 'Markanıza özel web siteleri, e-ticaret ve yazılım.' )
    && str_contains( $live_new, 'Bakım ve geliştirme' )
    && str_contains( $live_new, 'Ürün, ödeme ve kargo süreçleri bir arada çalışan online mağazalar.' )
    && str_contains( $live_new, 'Keşif ve Planlama' )
    && str_contains( $live_new, 'İş sahibinin özel üretim açıklaması.' ),
    'Only stock Studio, Bento and Process fields update while edited content remains' );
setup_check( get_post_meta( $agency_state['pages']['home'], '_codela_agency_live_content_backup_v1', true )['layout'] === $live_old
    && ! codela_agency_demo_upgrade_live_studio_bento_v1(),
    'Live homepage migration backs up old content and cannot run twice' );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $agency_home_layout ) );
// Verify a pristine pre-1.2.17 starter is upgraded once and can be restored.
$legacy_home_layout = codela_agency_demo_legacy_home_layout();
setup_check( ! is_wp_error( codela_sections_validate_meta( $legacy_home_layout ) ) &&
    str_contains( $legacy_home_layout, 'agency-starter-cards' ), 'Old starter fingerprint is valid' );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $legacy_home_layout ) );
setup_check( codela_agency_demo_upgrade_pristine_home(), 'Pristine Codela-owned starter migrates to 3D Scroll' );
setup_check( get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true ) === $agency_home_layout &&
    get_post_meta( $agency_state['pages']['home'], '_codela_agency_hero_backup_v1', true )['layout'] === $legacy_home_layout,
    'Exact previous starter is backed up; converted page matches fresh 3D starter' );
setup_check( ! codela_agency_demo_upgrade_pristine_home(),
    '3D starter migration cannot overwrite or duplicate an already upgraded layout' );
// Upgrade exactly the untouched 1.2.17 starter to the V2 copy (with backup).
$previous_agency_layout = codela_agency_demo_previous_home_layout();
setup_check( ! is_wp_error( codela_sections_validate_meta( $previous_agency_layout ) ) &&
    str_contains( $previous_agency_layout, 'Tasarım, e-ticaret ve yazılım.' ),
    '1.2.17 editor layout fingerprint is valid' );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $previous_agency_layout ) );
setup_check( codela_agency_demo_upgrade_minimal_home(),
    'Only untouched Codela-owned 1.2.17 homepage upgrades to approved V2 copy' );
setup_check( get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true ) === $agency_home_layout &&
    get_post_meta( $agency_state['pages']['home'], '_codela_agency_minimal_backup_v1', true )['layout'] === $previous_agency_layout,
    'Minimal starter upgrades only editor copy and stores exact recoverable 1.2.17 layout' );
setup_check( ! codela_agency_demo_upgrade_minimal_home(), 'Minimal upgrade runs only once' );
// Only replace the pristine 1.2.18 hero fields: Services/Process edits survive.
$editorial_root = parse_blocks( $agency_home_layout )[0];
$editorial_root['innerBlocks'][0]['attrs']['data']['title'] = 'Web siteleri. E-ticaret. Özel yazılım.';
$editorial_root['innerBlocks'][0]['attrs']['data']['description'] = 'İşinizi büyüten dijital deneyimleri tasarlıyor, geliştiriyor ve yayına alıyoruz.';
$prior_editorial_layout = serialize_block( $editorial_root );
setup_check( ! is_wp_error( codela_sections_validate_meta( $prior_editorial_layout ) ),
    'Prior 1.2.18 default Agency layout is valid' );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $prior_editorial_layout ) );
setup_check( codela_agency_demo_upgrade_editorial_home(),
    '1.2.18 untouched welcome copy upgrades without recreating the page' );
setup_check( get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true ) === $agency_home_layout &&
    get_post_meta( $agency_state['pages']['home'], '_codela_agency_editorial_backup_v1', true )['layout'] === $prior_editorial_layout,
    'Approved Editorial Light is persisted, with an exact fallback backup' );
setup_check( ! codela_agency_demo_upgrade_editorial_home(),
    'Already upgraded editorial copy never repeats' );
$custom_services_root = $editorial_root;
$custom_services_root['innerBlocks'][1]['attrs']['data']['title'] = 'Özel hizmetlerimiz';
$services_edit = serialize_block( $custom_services_root );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $services_edit ) );
setup_check( codela_agency_demo_upgrade_editorial_home() &&
    str_contains( get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true ), 'Özel hizmetlerimiz' ),
    'Custom Services remain intact when default hero text is upgraded' );
$custom_hero_root = $editorial_root;
$custom_hero_root['innerBlocks'][0]['attrs']['data']['title'] = 'Bize özel açılış başlığı';
$custom_hero = serialize_block( $custom_hero_root );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $custom_hero ) );
setup_check( ! codela_agency_demo_upgrade_editorial_home() &&
    get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true ) === $custom_hero,
    'Personally edited hero copy is never replaced' );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $agency_home_layout ) );
// MONA Stage 1: migrate ONLY the original welcome; preserve edited sibling blocks.
$studio_root = parse_blocks( $agency_home_layout )[0];
$studio_root['innerBlocks'][1]['attrs']['data']['title'] = 'Kullanıcı tarafından düzenlenmiş hizmetler';
$studio_previous = serialize_block( $studio_root );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $studio_previous ) );
setup_check( codela_agency_demo_upgrade_studio_home(), 'Verified Codela-owned starter migrates to MONA Studio' );
$studio_new = get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true );
$studio_blocks = parse_blocks( $studio_new )[0]['innerBlocks'] ?? [];
setup_check( 'codela/section-agency-studio' === $studio_blocks[0]['blockName'] &&
    'agency-starter-studio' === $studio_blocks[0]['attrs']['data']['id'] &&
    'Kullanıcı tarafından düzenlenmiş hizmetler' === $studio_blocks[1]['attrs']['data']['title'] &&
    'codela/section-agency-process' === $studio_blocks[2]['blockName'],
    'Stage 1 does not replace manually edited Services or the existing Process' );
setup_check( get_post_meta( $agency_state['pages']['home'], '_codela_agency_studio_backup_v1', true )['layout'] === $studio_previous,
    'Studio saves a byte-for-byte backup before modifying the editor layout' );
setup_check( ! codela_agency_demo_upgrade_studio_home(), 'Studio migration is idempotent' );
$studio_custom = parse_blocks( $agency_home_layout )[0];
$studio_custom['innerBlocks'][0]['attrs']['data']['title'] = 'Kişisel açılış';
$studio_custom_layout = serialize_block( $studio_custom );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $studio_custom_layout ) );
setup_check( ! codela_agency_demo_upgrade_studio_home() &&
    get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true ) === $studio_custom_layout,
    'Studio does not overwrite custom homepage copy even when Codela owns the page' );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $agency_home_layout ) );
// A user's customized layout must NEVER be rewritten.
$custom_previous = str_replace( 'Tasarım, e-ticaret ve yazılım.', 'Özel ajans vitrini.', $previous_agency_layout );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $custom_previous ) );
setup_check( ! codela_agency_demo_upgrade_minimal_home() &&
    get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true ) === $custom_previous,
    'Customized 1.2.17 Agency content remains untouched' );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $agency_home_layout ) );
// MONA phase 2: convert only pristine Services, even with an already customised Hero.
$bento_root = parse_blocks( $agency_home_layout )[0];
$bento_root['innerBlocks'][0] = codela_agency_demo_section(
  'agency-studio', 'agency-starter-studio', 'Markanız için dijitalin ötesinde.',
  'Web tasarım, e-ticaret ve özel yazılım çözümleri.' );
$bento_root['innerBlocks'][2]['attrs']['data']['title'] = 'Özel süreç başlığı';
$bento_before = serialize_block( $bento_root );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $bento_before ) );
setup_check( codela_agency_demo_upgrade_bento_home(), 'Unedited owned Services section migrates to MONA Bento' );
$bento_after = get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true );
$bento_blocks = parse_blocks( $bento_after )[0]['innerBlocks'] ?? [];
setup_check( 'codela/section-agency-studio' === $bento_blocks[0]['blockName'] &&
  'codela/section-agency-bento' === $bento_blocks[1]['blockName'] &&
  'Uzmanlık Alanları' === $bento_blocks[1]['attrs']['data']['title'] &&
  4 === count( $bento_blocks[1]['attrs']['data']['items'] ?? [] ) &&
  'Özel süreç başlığı' === $bento_blocks[2]['attrs']['data']['title'],
  'Bento changes no unrelated Hero, Process, or native pages' );
setup_check( get_post_meta( $agency_state['pages']['home'], '_codela_agency_bento_backup_v1', true )['layout'] === $bento_before,
  'Bento transition saves the original exact serialized page layout' );
setup_check( ! codela_agency_demo_upgrade_bento_home(), 'Bento one-time migration cannot overwrite updated layout' );
$edited_services = parse_blocks( $agency_home_layout )[0];
$edited_services['innerBlocks'][1]['attrs']['data']['items'][0]['title'] = 'Müşterinin değiştirdiği hizmet';
$edited_bento_before = serialize_block( $edited_services );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $edited_bento_before ) );
setup_check( ! codela_agency_demo_upgrade_bento_home() &&
  get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true ) === $edited_bento_before,
  'Personally edited Services copy never silently gets overwritten' );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $agency_home_layout ) );
// The live portfolio transformation preserves every original block.
$portfolio_layout = codela_agency_portfolio_layout( $agency_home_layout, 'home' );
$portfolio_blocks = parse_blocks( $portfolio_layout )[0]['innerBlocks'];
$portfolio_before = parse_blocks( $agency_home_layout )[0]['innerBlocks'];
setup_check( count($portfolio_blocks) === count($portfolio_before)+1
    && $portfolio_blocks[2]['attrs']['data']['id']==='codela-own-technology-home'
    && $portfolio_blocks[0]===$portfolio_before[0] && $portfolio_blocks[1]===$portfolio_before[1]
    && $portfolio_blocks[3]===$portfolio_before[2], 'Insert portfolio between services and process; original blocks unchanged' );
setup_check( codela_agency_portfolio_layout($portfolio_layout,'home')===$portfolio_layout, 'Portfolio migration idempotent' );
setup_check( str_contains( codela_sections_content_fallback('info',$portfolio_blocks[2]['attrs']['data']), 'https://wordpress.org/plugins/codela-commerce-toolkit/' ), 'Native fallback renders verified public link' );
$portfolio_about = codela_agency_portfolio_layout(codela_agency_demo_layout('hakkimizda'),'hakkimizda');
setup_check( count(parse_blocks($portfolio_about)[0]['innerBlocks'])===2, 'About keeps existing composite and appends detailed technology cards' );
// MONA stage 3: four actual WordPress child pages, never replace an owned page after creation.
$detail_pages = codela_agency_demo_install_service_details();
setup_check( count($detail_pages) === 4, 'Four source service details created under the installed Services page' );
$reference = codela_agency_demo_detail_definitions();
foreach ($detail_pages as $slug => $id) {
    $page = get_post($id);
    $serialized = get_post_meta($id,CODELA_LAYOUT_META,true);
    $block = parse_blocks($serialized)[0]['innerBlocks'][0] ?? [];
    setup_check($page && 'publish' === $page->post_status &&
        (int)$page->post_parent === (int)$agency_state['pages']['hizmetler'] &&
        get_post_meta($id,'_codela_agency_service_detail_key',true)==='codela-agency-detail:1:'.$slug &&
        $block['blockName'] === 'codela/section-agency-detail' &&
        ($block['attrs']['data']['variant']??'') === $reference[$slug]['variant'] &&
        count($block['attrs']['data']['items']??[]) === 4 &&
        !is_wp_error(codela_sections_validate_meta($serialized)),
        'Each new page has an owned parent, exact source data and valid native editor section: '.$slug);
}
setup_check(codela_agency_demo_install_service_details()===$detail_pages,
    'A second service-page install cannot produce duplicate WordPress pages');
$web_id=$detail_pages['web-tasarimi'];
$web_saved=get_post_meta($web_id,CODELA_LAYOUT_META,true);
$web_root=parse_blocks($web_saved)[0];
$web_root['innerBlocks'][0]['attrs']['data']['title']='Müşterinin düzenlediği Web';
$web_custom=serialize_block($web_root);
update_post_meta($web_id,CODELA_LAYOUT_META,wp_slash($web_custom));
setup_check(codela_agency_demo_install_service_details()===$detail_pages &&
    get_post_meta($web_id,CODELA_LAYOUT_META,true)===$web_custom,
    'Subsequent installs preserve an edited service detail without rewriting it');
update_post_meta($web_id,CODELA_LAYOUT_META,wp_slash($web_saved));
// MONA Stage 4: migrate ONLY the Codela-owned pristine Contact native pattern.
$contact_id = (int) $agency_state['pages']['iletisim'];
$contact_original = get_post_field('post_content',$contact_id);
$contact_original_layout = get_post_meta($contact_id,CODELA_LAYOUT_META,true);
setup_check(str_contains($contact_original,'codela-storefront/agency-contact') &&
    ''===$contact_original_layout, 'Contact fixture starts as the untouched Agency native pattern');
wp_update_post(['ID'=>$contact_id,'post_content'=>$contact_original."\n<!-- user edited -->"]);
setup_check(!codela_agency_demo_upgrade_contact_bento() &&
    str_contains(get_post_field('post_content',$contact_id),'user edited'),
    'Contact Bento cannot overwrite personally edited WordPress content');
wp_update_post(['ID'=>$contact_id,'post_content'=>$contact_original]);
setup_check(codela_agency_demo_upgrade_contact_bento(),
    'Pristine owned Agency Contact page becomes native MONA Contact Bento');
$contact_layout = get_post_meta($contact_id,CODELA_LAYOUT_META,true);
$contact_block = parse_blocks($contact_layout)[0]['innerBlocks'][0]??[];
setup_check(''===get_post_field('post_content',$contact_id) &&
    'codela/section-agency-contact-bento'===($contact_block['blockName']??'') &&
    'Birlikte başlayalım.'===($contact_block['attrs']['data']['title']??'') &&
    ''===($contact_block['attrs']['data']['public_email']??'missing') &&
    ''===($contact_block['attrs']['data']['whatsapp_phone']??'missing') &&
    !is_wp_error(codela_sections_validate_meta($contact_layout)),
    'Contact Bento preserves native editor contract and never seeds fake contacts');
$contact_backup=get_post_meta($contact_id,'_codela_agency_contact_bento_backup_v1',true);
setup_check($contact_backup['content']===$contact_original &&
    $contact_backup['layout']===$contact_original_layout,
    'Byte-for-byte old Contact pattern and layout are recoverable');
setup_check(!codela_agency_demo_upgrade_contact_bento() &&
    get_post_meta($contact_id,CODELA_LAYOUT_META,true)===$contact_layout,
    'Contact migration is idempotent and does not rewrite the new layout');
// MONA stage 5: one owned standalone Project Start page, exact editor data and no duplicate.
$project_id = codela_agency_demo_install_project_page();
$project_layout = $project_id ? get_post_meta($project_id,CODELA_LAYOUT_META,true) : '';
$project_block = $project_layout ? (parse_blocks($project_layout)[0]['innerBlocks'][0]??[]) : [];
setup_check($project_id>0 && 'publish'===get_post_status($project_id)
    && 'codela-agency-project:1'===get_post_meta($project_id,'_codela_agency_project_key',true)
    && 'codela/section-agency-project'===($project_block['blockName']??'')
    && 'Neye odaklanıyoruz?'===($project_block['attrs']['data']['title']??'')
    && !is_wp_error(codela_sections_validate_meta($project_layout)),
    'Codela installs real native editable Project Start without replacing existing pages');
setup_check($project_id===codela_agency_demo_install_project_page(),
    'Project Start installation is idempotent');
$edited_project=parse_blocks($project_layout)[0];
$edited_project['innerBlocks'][0]['attrs']['data']['title']='Müşterinin başlığı';
$custom_project=serialize_block($edited_project);
update_post_meta($project_id,CODELA_LAYOUT_META,wp_slash($custom_project));
setup_check($project_id===codela_agency_demo_install_project_page() &&
    get_post_meta($project_id,CODELA_LAYOUT_META,true)===$custom_project,
    'Reinstall never overwrites a customized Project Start page');
update_post_meta($project_id,CODELA_LAYOUT_META,wp_slash($project_layout));
$activated_commerce=codela_theme_preset_activate('commerce');
setup_check($activated_commerce['preset']==='commerce'&&codela_theme_preset_is_active('commerce')&&!codela_theme_preset_is_active('agency'),'Commerce can be re-selected without reimport');
setup_check(get_post_field('post_content',$original)==='KEEP THIS CONTENT'&&get_post_meta($agency_state['pages']['home'],CODELA_LAYOUT_META,true)===$agency_home_layout,'Preset switching does not delete original content or widgets');
setup_check('publish'===get_post_status($state['page']['home'])&&''===get_post_meta($state['page']['home'],'_codela_preset_suspended',true),'Same Commerce homepage restored');
setup_check('draft'===get_post_status($agency_state['pages']['home'])&&'draft'===get_post_status($project_id),'Inactive Agency home and project suspended');
$before_switch_home=(int)get_option('page_on_front');
$before_switch_menu=get_theme_mod('nav_menu_locations');
$before_switch_status=[];
foreach(array_merge(array_values($state['page']),array_values($agency_state['pages']),[$project_id]) as $id){
    $before_switch_status[$id]=[get_post_status($id),get_post_meta($id,'_codela_preset_suspended',true)];
}
// Force a write failure after restoring the Agency pages and assigning its menu.
$deny_archive=static function($data,$postarr)use($state){
    if((int)($postarr['ID']??0)===(int)$state['page']['home']&&'draft'===($data['post_status']??'')){$data['post_status']='publish';}
    return $data;
};
add_filter('wp_insert_post_data',$deny_archive,10,2);
$transition_failed=false;
try{codela_theme_preset_activate('agency');}catch(RuntimeException $e){$transition_failed=true;}finally{remove_filter('wp_insert_post_data',$deny_archive,10);}
setup_check($transition_failed&&$before_switch_home===(int)get_option('page_on_front')&&$before_switch_menu===get_theme_mod('nav_menu_locations'),'Failed transition rolls back homepage and menu');
foreach($before_switch_status as $id=>$previous){
    setup_check($previous===[get_post_status($id),get_post_meta($id,'_codela_preset_suspended',true)],'Failed transition restores page status and ownership journal: '.$id);
}
codela_theme_preset_activate('agency');
setup_check('publish'===get_post_status($project_id)&&$project_id===codela_agency_demo_install_project_page(),'Project page restored with original ID');
setup_check('publish'===get_post_status($agency_state['pages']['home']),'Agency home restored with original ID');
// A user-created child must not lose a reachable ancestor; an intentional draft is never revived.
$shared_parent=(int)$agency_state['pages']['hizmetler'];
$custom_child=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'Merchant child','post_parent'=>$shared_parent]);
$intentional_draft=(int)$agency_state['pages']['iletisim'];
wp_update_post(['ID'=>$intentional_draft,'post_status'=>'draft']);
codela_theme_preset_activate('commerce');
setup_check('publish'===get_post_status($custom_child)&&'publish'===get_post_status($shared_parent),'User child and ancestor remain public');
setup_check('draft'===get_post_status($intentional_draft)&&''===get_post_meta($intentional_draft,'_codela_preset_suspended',true),'Intentional draft never receives lifecycle marker');
codela_theme_preset_activate('agency');
setup_check('draft'===get_post_status($intentional_draft),'Intentional draft is not republished');
wp_delete_post($custom_child,true); // Isolated test fixture only.
wp_update_post(['ID'=>$intentional_draft,'post_status'=>'publish']);
codela_theme_preset_activate('commerce');

$invalid_preset=false;try{codela_theme_preset_activate('unknown');}catch(InvalidArgumentException $e){$invalid_preset=true;}setup_check($invalid_preset,'Only declared presets can activate');

$agency_again=codela_agency_demo_step(true);setup_check($agency_again['done'],'Agency install does not duplicate on repeat');
// Regression: the old Agency mode could point the WordPress homepage to the
// separate E-Commerce sample. Rebinding the existing Agency menu must replace
// the home link in place, never add a second "Ana Sayfa".
codela_theme_preset_activate('agency'); // Read its currently public menu links.
$old_agency_home=$agency_state['pages'];$old_agency_home['home']=$state['page']['home'];
$agency_menu_id=codela_agency_demo_menu($old_agency_home);
$agency_menu_id=codela_agency_demo_menu($agency_state['pages']);
$agency_menu_items=wp_get_nav_menu_items($agency_menu_id);
$home_links=array_values(array_filter($agency_menu_items,static fn($item)=>trim($item->title)==='Ana Sayfa'));
setup_check(count($agency_menu_items)===4&&count($home_links)===1&&(int)$home_links[0]->object_id===(int)$agency_state['pages']['home'],
    'Agency shop-to-agency homepage repair keeps one menu home link');
codela_theme_preset_activate('commerce');
wp_update_post(['ID'=>$agency_state['pages']['home'],'post_title'=>'Edited agency home']);
setup_check(codela_agency_demo_page('home')===$agency_state['pages']['home']&&get_the_title($agency_state['pages']['home'])==='Edited agency home','Agent-owned demo preserves user edits');


// Regression: refresh pages installed by an older Agency demo without
// replacing edited cards, custom page text or the currently selected shop.
$shop_before_refresh = (int) get_option( 'page_on_front' );
$shop_menu_before_refresh = (int) ( get_theme_mod( 'nav_menu_locations' )['primary'] ?? 0 );
$old_home_blocks = parse_blocks( $agency_home_layout )[0]['innerBlocks'];
$legacy_cards = ( parse_blocks( codela_agency_demo_legacy_home_layout() )[0]['innerBlocks'] ?? [] )[0];
$legacy_cards['attrs']['data']['items'][0]['title'] = 'Özel düzenlenmiş kart';
$legacy_scroll = codela_agency_demo_section( 'agency-scroll', 'agency-starter-scroll',
    'Tasarım, E-Ticaret ve Yazılım. Tek Ajansta.', 'Kullanıcıya ait 3D alan.',
    [ [ 'Kurumsal', 'Özel Tema & Elementor' ],
      [ 'E-Ticaret', 'WooCommerce & POS' ],
      [ 'Yazılım', 'Özel Eklenti & API' ] ] );
$old_home = serialize_block( codela_sections_root_block( [ $legacy_cards, $legacy_scroll ] ) );
setup_check( ! is_wp_error( codela_sections_validate_meta( $old_home ) ), 'Legacy agency homepage layout is valid' );
update_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, wp_slash( $old_home ) );
$old_home_stored = get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true );
foreach ( [ 'hizmetler', 'hakkimizda', 'iletisim' ] as $key ) {
    wp_update_post( [ 'ID' => $agency_state['pages'][ $key ], 'post_content' => '' ] );
    update_post_meta( $agency_state['pages'][ $key ], CODELA_LAYOUT_META, wp_slash( codela_agency_demo_layout( $key ) ) );
}
wp_update_post( [ 'ID' => $agency_state['pages']['hakkimizda'], 'post_content' => 'Kullanıcının özgün hakkımızda metni.' ] );
$refresh = codela_agency_demo_refresh_pages( $agency_state );
setup_check( count( $refresh['updated'] ) === 3 && ! empty( $refresh['preserved'] )
    && count( $refresh['preserved'] ) === 1, 'Only three original Agency pages refresh; custom About is preserved' );
$updated_home = get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true );
setup_check( str_contains( $updated_home, 'Özel düzenlenmiş kart' )
    && str_contains( $updated_home, 'agency-starter-scroll' )
    && str_contains( $updated_home, 'agency-starter-services' )
    && str_contains( $updated_home, 'agency-starter-process' ), 'Old cards and 3D section survive while missing widgets appear' );
setup_check( ! is_wp_error( codela_sections_validate_meta( $updated_home ) ), 'Updated homepage validates against live section schema' );
foreach ( [ 'hizmetler' => 'agency-services', 'iletisim' => 'agency-contact' ] as $key => $pattern ) {
    $id = $agency_state['pages'][ $key ];
    setup_check( str_contains( get_post_field( 'post_content', $id ), 'codela-storefront/' . $pattern )
        && '' === get_post_meta( $id, CODELA_LAYOUT_META, true ), 'Untouched ' . $key . ' becomes full native pattern without duplicate layout' );
    setup_check( get_post_meta( $id, '_codela_agency_refresh_backup_v2', true )['layout'] === codela_agency_demo_layout( $key ),
        'Old ' . $key . ' sample layout is backed up' );
}
setup_check( get_post_field( 'post_content', $agency_state['pages']['hakkimizda'] ) === 'Kullanıcının özgün hakkımızda metni.',
    'Customized About paragraph stays byte-for-byte intact' );
setup_check( get_post_meta( $agency_state['pages']['home'], '_codela_agency_refresh_backup_v2', true )['layout'] === $old_home_stored,
    'Original Agency homepage backup retains custom card copy' );
setup_check( $shop_before_refresh === (int) get_option( 'page_on_front' )
    && $shop_menu_before_refresh === (int) ( get_theme_mod( 'nav_menu_locations' )['primary'] ?? 0 ),
    'Legacy Agency refresh never switches the active E-Commerce front page or menu' );
$refresh_repeat = codela_agency_demo_refresh_pages( $agency_state );
setup_check( [] === $refresh_repeat['updated']
    && get_post_meta( $agency_state['pages']['home'], CODELA_LAYOUT_META, true ) === $updated_home,
    'Repeated Agency refresh is idempotent' );


// Old sites may have four Agency page IDs but no v1 ownership markers.
// Do not overwrite any of those pages; generate one private new home preview.
$unowned_originals = [];
foreach ( $agency_state['pages'] as $key => $id ) {
    $unowned_originals[ $key ] = [
        'content' => get_post_field( 'post_content', $id ),
        'layout' => get_post_meta( $id, CODELA_LAYOUT_META, true ),
    ];
    delete_post_meta( $id, '_codela_agency_demo_key' );
}
// Virtual preview must not create WordPress pages, postmeta or revisions.
$before_virtual = (int) wp_count_posts( 'page' )->private;
$unowned_refresh = codela_agency_demo_refresh_pages( $agency_state );
setup_check( 0 === (int) ( $unowned_refresh['preview_id'] ?? -1 )
    && $unowned_refresh['preview'] === codela_preset_preview_url( 'agency' ),
    'Legacy Agency pages provide a signed virtual preview, not a private post' );
setup_check( (int) wp_count_posts( 'page' )->private === $before_virtual,
    'Read-only preview generates no database posts or revisions' );
foreach ( $agency_state['pages'] as $key => $id ) {
    setup_check( get_post_field( 'post_content', $id ) === $unowned_originals[ $key ]['content']
        && get_post_meta( $id, CODELA_LAYOUT_META, true ) === $unowned_originals[ $key ]['layout'],
        'Unowned existing Agency page remains untouched: ' . $key );
}
setup_check( (int) get_option( 'page_on_front' ) === $shop_before_refresh
    && (int) ( get_theme_mod( 'nav_menu_locations' )['primary'] ?? 0 ) === $shop_menu_before_refresh,
    'Virtual preview never changes the shop homepage or menu' );
$unowned_again = codela_agency_demo_refresh_pages( $agency_state );
setup_check( $unowned_again['preview'] === $unowned_refresh['preview']
    && (int) wp_count_posts( 'page' )->private === $before_virtual,
    'Repeated preview never allocates persistent records' );

// The preceding legacy scenario deliberately removed ownership metadata.
$unowned_switch_blocked = false;
try { codela_theme_preset_activate( 'agency' ); }
catch ( RuntimeException $error ) { $unowned_switch_blocked = true; }
setup_check( $unowned_switch_blocked && 'draft' === get_post_status( $agency_state['pages']['home'] ), 'Unowned suspended homepage cannot be republished' );
// Restore original synthetic ownership before browser tests reuse this fixture.
foreach ( $agency_state['pages'] as $key => $id ) {
    update_post_meta( $id, '_codela_agency_demo_key', 'codela-agency-starter:1:' . $key );
}
setup_check( isset( codela_preset_owned_pages( 'agency' )[$agency_state['pages']['home']] ), 'Browser fixture owns suspended homepage' );

// Exercise the actual authenticated AJAX handler with a valid subscriber nonce and a GET.
class SetupAjaxStopped extends RuntimeException {}
if(!defined('DOING_AJAX'))define('DOING_AJAX',true);
add_filter('wp_die_ajax_handler',static function(){return static function(){throw new SetupAjaxStopped();};});
$subscriber=wp_create_user('setup-subscriber','subscriber-test-local','subscriber@example.test');
setup_check(!is_wp_error($subscriber),'Subscriber fixture');wp_set_current_user($subscriber);
$_SERVER['REQUEST_METHOD']='POST';$_REQUEST['nonce']=wp_create_nonce('codela_theme_demo');
$journal=get_option(CODELA_DEMO_STATE);ob_start();try{do_action('wp_ajax_codela_theme_demo');}catch(SetupAjaxStopped $e){}$denied=json_decode(ob_get_clean(),true);
setup_check(isset($denied['success'])&&!$denied['success']&&get_option(CODELA_DEMO_STATE)===$journal,'Subscriber with valid nonce cannot import');
wp_set_current_user(1);$_SERVER['REQUEST_METHOD']='GET';$_REQUEST['nonce']=wp_create_nonce('codela_theme_demo');
ob_start();try{do_action('wp_ajax_codela_theme_demo');}catch(SetupAjaxStopped $e){}$denied=json_decode(ob_get_clean(),true);
setup_check(isset($denied['success'])&&!$denied['success']&&get_option(CODELA_DEMO_STATE)===$journal,'GET cannot mutate demo');
$_SERVER['REQUEST_METHOD']='POST';
if(getenv('SF_REPORT_DIR')){wp_mkdir_p(getenv('SF_REPORT_DIR'));file_put_contents(getenv('SF_REPORT_DIR').'/theme-setup.json',wp_json_encode(['wordpress'=>get_bloginfo('version'),'woocommerce'=>WC_VERSION,'demo'=>$result,'native_upgrade'=>true,'counts'=>$counts,'simple_product'=>$state['product']['atlas-saksi'],'cart_url'=>get_permalink($state['woo']['cart']),'checkout_url'=>get_permalink($state['woo']['checkout'])]));}

echo "Real WP/Woo demo retry, concurrency, idempotency, variations, native ownership, corrupt package rejection and native update preservation passed.\n";


// Persistent, non-empty first-load regression fixture (isolated WordPress only).
$brain_project = wp_insert_post( [ 'post_type' => 'cdl_client_project', 'post_status' => 'publish', 'post_title' => 'Brain acceptance project' ], true );
if ( is_wp_error( $brain_project ) ) { throw new RuntimeException( $brain_project->get_error_message() ); }
foreach ( [ 'open', 'review' ] as $brain_status ) {
    $brain_request = wp_insert_post( [ 'post_type' => 'cdl_client_request', 'post_status' => 'publish', 'post_parent' => $brain_project, 'post_title' => 'Brain acceptance ' . $brain_status ], true );
    if ( is_wp_error( $brain_request ) ) { throw new RuntimeException( $brain_request->get_error_message() ); }
    update_post_meta( $brain_request, '_cdl_portal_request_status', $brain_status );
}
update_option( 'codela_client_portal_enabled', 'on' );
$brain_test_theme_settings = get_option( 'codela_theme_settings', [] );
$brain_test_theme_settings['account_projects_enabled'] = true;
update_option( 'codela_theme_settings', $brain_test_theme_settings );

wp_insert_user( [ 'user_login' => 'brain-reader', 'user_pass' => 'reader-local-test', 'user_email' => 'reader@example.test', 'role' => 'subscriber' ] );
