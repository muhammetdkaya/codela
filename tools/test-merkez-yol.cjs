'use strict';
/**
 * codela.dev'in açılışı gerçek tarayıcıda baştan sona yürünür: taraf, tasarım, ön izleme, temanın girişi, tabela, e-posta kodu, mağaza, panel.
 *
 * ENGINE chromium ya da webkit (iPhone ve Mac Safari'nin motoru). SITE (klasör), SITE_URL ve ADMIN ister; WP ile wp-cli komutu,
 * SHOTS ile ekran görüntülerinin klasörü verilebilir. tools/test-merkez-trials.py'den sonra çalışır: onun “ev” örneğini kullanır.
 * Yalnız deneme sitesinde çalıştırın: üye ve mağaza açar, ayarları değiştirir, sonunda eski hâline getirir.
 */
const { chromium, webkit } = require( 'playwright' );
const { execFileSync } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );

const ENGINE = process.env.ENGINE || 'chromium', URL_ = process.env.SITE_URL.replace( /\/$/, '' ), SITE = process.env.SITE, SHOTS = process.env.SHOTS || '';
const WP = ( process.env.WP || 'wp' ).split( ' ' ), TAG = `yol-${ Date.now().toString( 36 ) }`;
const SIZES = { telefon: [ 393, 760, true ], kucuk: [ 375, 548, true ], genis: [ 1280, 800, false ] };
const found = [], post = path.join( SITE, 'wp-content/mu-plugins/yol-posta.php' );
let checked = 0;

const wp = ( code ) => JSON.parse( execFileSync( WP[ 0 ], [ ...WP.slice( 1 ), 'eval', `use Codela\\Merkez\\Trials; echo '@@' . wp_json_encode((static function(){ ${ code } })());`, `--path=${ SITE }`, `--user=${ process.env.ADMIN }` ], { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } ).split( '@@' ).pop() );
const expect = ( ok, text, seen = '' ) => {
	checked++;
	if ( ! ok ) {
		found.push( `${ text }${ seen === '' ? '' : ` — ${ JSON.stringify( seen ).slice( 0, 300 ) }` }` );
	}
};

/** Every page on the way: nothing sticks out sideways, and no field is small enough for iPhone to zoom into. */
async function look( page, where, name ) {
	if ( SHOTS ) {
		fs.mkdirSync( SHOTS, { recursive: true } );
		await page.screenshot( { path: path.join( SHOTS, `${ ENGINE }-${ where }-${ name }.png` ) } );
	}
	const seen = await page.evaluate( () => ( {
		wide: document.scrollingElement.scrollWidth - document.documentElement.clientWidth,
		small: [ ...document.querySelectorAll( 'input:not([type=hidden],[type=checkbox],[type=radio],[type=file]),textarea,select' ) ].filter( ( e ) => e.checkVisibility() && parseFloat( getComputedStyle( e ).fontSize ) < 16 ).map( ( e ) => e.name || e.className ),
	} ) );
	expect( seen.wide <= 0, `${ where }/${ name }: sayfa yana taşıyor`, seen.wide );
	expect( ! seen.small.length, `${ where }/${ name }: yazı alanı 16 pikselden küçük, iPhone ekranı büyütür`, seen.small );
}

const letter = () => ( fs.readFileSync( `${ post }.txt`, 'utf8' ).match( /^(\d{6}) Codela/gm ) || [] ).pop()?.slice( 0, 6 );

/** The theme's own sign-in: the address first, then what it asks of a new member. */
async function join( page, press, mail ) {
	await page.fill( '.sf-smart-identity', mail );
	await page.press( '.sf-smart-identity', 'Enter' );
	await page.waitForSelector( '#reg_password', { state: 'visible' } );
	await page.waitForTimeout( 900 );
	await page.fill( '#sf-account [name=first_name]', 'Yol' );
	await page.fill( '#sf-account [name=last_name]', 'Denemesi' );
	await page.fill( '#reg_password', 'deneme-1234' );
}

async function walk( browser, where ) {
	// The theme answers only so many questions about an address in a quarter of an hour; three walks in a row would use them up.
	wp( 'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%sf_auth_lookup_%\'" ); wp_cache_flush(); return true;' );
	const [ width, height, touch ] = SIZES[ where ], still = 1100, mail = `${ TAG }-${ where }@example.test`;
	const context = await browser.newContext( { viewport: { width, height }, deviceScaleFactor: touch ? 2 : 1, isMobile: touch, hasTouch: touch, locale: 'tr-TR' } );
	const page = await context.newPage(), press = ( selector ) => ( touch ? page.locator( selector ).first().tap() : page.locator( selector ).first().click() );
	page.on( 'pageerror', ( error ) => /opt-in|transition was skipped/i.test( String( error ) ) || found.push( `${ where }: sayfa hatası — ${ String( error ).slice( 0, 300 ) }` ) );
	page.setDefaultTimeout( 20000 );

	const on = ( name ) => page.evaluate( ( n ) => !! document.querySelector( `.cf-${ n }.is-on` ), name );
	const reloads = []; // The steps of the opening are one page: none of them reads it again.

	await page.goto( `${ URL_ }/` );
	await page.waitForTimeout( still + 1200 );
	await look( page, where, '01-acilis' );
	page.on( 'request', ( request ) => request.isNavigationRequest() && request.frame() === page.mainFrame() && reloads.push( request.url() ) );
	// The header and the menu are the theme's own, the same as on every other page.
	await press( '.sf-header [data-panel=menu]' );
	await page.waitForTimeout( 500 );
	await look( page, where, '00-menu' );
	expect( await page.evaluate( () => document.querySelector( '#sf-panel' ).open && document.querySelector( '#sf-menu a' )?.checkVisibility() ), `${ where }: temanın menüsü açılmadı ya da boş` );
	await press( '#sf-panel .sf-panel-top .sf-close' );
	await page.waitForTimeout( 400 );
	expect( await on( 'hello' ) && await page.evaluate( () => ! document.querySelector( '#sf-panel' ).open ), `${ where }: menü kapanmadı` );
	await press( '[data-side=firms]' );
	await page.waitForTimeout( 1600 );
	await look( page, where, '12-kurumsal' );
	await press( '.cf-card' );
	await page.waitForTimeout( still );
	await look( page, where, '13-ornek' );
	await page.goBack();
	await page.waitForTimeout( still );
	await page.goBack();
	await page.waitForTimeout( still );
	expect( await on( 'hello' ), `${ where }: geri hareketi ilk ekrana dönmedi` );
	await press( '[data-side=shops]' );
	await page.waitForTimeout( 1600 );
	await look( page, where, '02-tasarimlar' );
	await press( '.cf-card' );
	await page.waitForTimeout( still );
	await look( page, where, '03-tasarim' );
	const [ seen ] = await Promise.all( [ context.waitForEvent( 'page' ), press( '.cf-take a' ) ] );
	await seen.waitForLoadState();
	await seen.waitForTimeout( still );
	await look( seen, where, '03-on-izleme' );
	expect( /\/deneme\/onizle-/.test( seen.url() ) && await seen.evaluate( () => !! document.querySelector( '.codela-show a' ) && document.querySelectorAll( 'a[href*="/onizle-"]' ).length > 4 ), `${ where }: ön izleme gerçek mağazayı açmadı`, seen.url() );
	await seen.close();
	await page.goBack();
	await page.waitForTimeout( still );
	expect( await on( 'list' ), `${ where }: geri hareketi tasarım listesine dönmedi` );
	await press( '.cf-card' );
	await page.waitForTimeout( still );
	await press( '.cf-take button' );
	await page.waitForSelector( '#sf-panel.cf-here .sf-smart-identity' );
	await page.waitForTimeout( still );
	await look( page, where, '04-giris' );
	expect( await page.evaluate( () => document.querySelector( '.cf-kept.is-here img' ) && ! document.querySelector( '#sf-panel:modal' ) ), `${ where }: seçilen tasarım girişte görünmüyor ya da giriş pencere olarak açıldı` );
	await press( '.sf-header [data-panel=menu]' );
	await page.waitForTimeout( 500 );
	await press( '#sf-panel .sf-panel-top .sf-close' );
	await page.waitForTimeout( 500 );
	expect( await page.evaluate( () => !! document.querySelector( '#sf-panel.cf-here #sf-account' )?.checkVisibility() ), `${ where }: menüden sonra giriş yerine dönmedi` );
	await join( page, press, mail );
	await look( page, where, '05-uyelik' );
	expect( ! reloads.length, `${ where }: açılış kendi adımlarında yeniden yüklendi`, reloads );
	await press( '.woocommerce-form-register__submit' );
	await page.waitForURL( /\/nokta\/ac\// );
	await page.waitForSelector( '.open [name=name]' );
	await page.waitForTimeout( 1400 );
	await look( page, where, '06-tabela' );

	await page.fill( '.open [name=name]', 'Ada Ev' );
	await press( '.open .primary' );
	await page.waitForSelector( '.oa-code' );
	await page.waitForTimeout( 900 );
	await look( page, where, '07-kod' );
	await page.fill( '.oa-code', letter() === '000000' ? '111111' : '000000' );
	await press( '.open .primary' );
	await page.waitForSelector( '.is-wrong' );
	await page.fill( '.oa-code', letter() );
	await press( '.open .primary' );
	await page.waitForSelector( '.oa-ways' );
	await page.waitForTimeout( 1300 );
	await look( page, where, '08-kuruluyor' );
	await page.waitForFunction( () => document.querySelector( '.oa-note' )?.textContent === 'Mağazan hazır', null, { timeout: 120000 } );
	await look( page, where, '09-hazir' );
	await press( '[data-way=""]' );
	await page.waitForURL( /\/deneme\//, { timeout: 60000 } );
	await page.waitForTimeout( 2500 );
	await look( page, where, '10-panel' );
	expect( await page.evaluate( () => document.body.innerText.trim().length > 40 ), `${ where }: mağazanın paneli boş açıldı`, page.url() );
	await page.goto( page.url().match( /.*\/deneme\/[^/]+\// )[ 0 ] );
	await page.waitForTimeout( 2500 );
	await look( page, where, '11-magaza' );
	expect( /Ada Ev/.test( await page.content() ), `${ where }: mağazada yazılan ad yok` );

	// An owner is not asked to open a store again: the front page leads to what is already there.
	await page.goto( `${ URL_ }/` );
	await page.waitForTimeout( 2000 );
	expect( /\/nokta\/$/.test( page.url() ), `${ where }: sitesi olan üye ana sayfada paneline geçmedi`, page.url() );
	await look( page, where, '14-nokta' );
	// Out, and back in with the address already written.
	await page.goto( `${ URL_ }/nokta/ayarlar/` );
	await page.waitForSelector( '#screen a[href*="action=logout"]' );
	// A slow site answers an earlier question while the person is leaving; that must not turn them back.
	const slow = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );
	await page.route( /merkez(\/|%2F)home/, async ( route ) => { await slow( 300 ); await route.fulfill( { status: 401, json: { code: 'rest_not_logged_in' } } ).catch( () => {} ); } );
	await page.route( /action=logout/, async ( route ) => { await slow( 900 ); await route.continue(); } );
	await page.evaluate( () => { import( 'codela-panel/api' ).then( ( api ) => api.get( 'home' ) ).catch( () => {} ); } );
	await page.locator( '#screen a[href*="action=logout"]' ).click();
	await page.waitForSelector( '.cf-sign.is-on' );
	await page.unrouteAll( { behavior: 'ignoreErrors' } );
	await page.waitForSelector( '#sf-panel.cf-here .sf-smart-identity' );
	await page.waitForTimeout( still );
	await look( page, where, '15-cikis' );
	expect( await page.evaluate( () => /Çıkış yapıldı/.test( document.querySelector( '.cf-kept' ).textContent ) ), `${ where }: çıkış söylenmedi` );
	await page.fill( '.sf-smart-identity', mail );
	await page.press( '.sf-smart-identity', 'Enter' );
	await page.waitForSelector( '.woocommerce-form-login [name=password]', { state: 'visible' } );
	await page.fill( '.woocommerce-form-login [name=password]', 'deneme-1234' );
	await page.press( '.woocommerce-form-login [name=password]', 'Enter' );
	await page.waitForURL( /\/nokta\/$/ );
	await context.close();
}

/** While members cannot open a store, what they choose still reaches the team: from the preview, through the sign-in, as a request. */
async function wish( browser ) {
	wp( '$o = get_option("codela_merkez_trials"); $o["who"] = "team"; update_option("codela_merkez_trials", $o); return true;' );
	const where = 'istek', context = await browser.newContext( { viewport: { width: 393, height: 760 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'tr-TR' } );
	const page = await context.newPage(), press = ( selector ) => page.locator( selector ).first().tap();
	page.setDefaultTimeout( 20000 );
	await page.goto( `${ URL_ }/deneme/onizle-luna/` );
	await page.locator( '.codela-show a' ).evaluate( ( link ) => link.click() );
	await page.waitForSelector( '#sf-panel.cf-here .sf-smart-identity' );
	await page.waitForTimeout( 900 );
	await look( page, where, '16-on-izlemeden' );
	await join( page, press, `${ TAG }-${ where }@example.test` );
	await press( '.woocommerce-form-register__submit' );
	await page.waitForSelector( '.open [name=name]' );
	await page.waitForTimeout( 1400 );
	await look( page, where, '17-istek' );
	await page.fill( '.open [name=name]', 'Ada Ev' );
	await press( '.open .primary' );
	await page.waitForSelector( '.oa-code' );
	await page.fill( '.oa-code', letter() );
	await press( '.open .primary' );
	await page.waitForURL( /\/nokta\/magaza\/\d+\/$/ );
	await page.waitForTimeout( 900 );
	await look( page, where, '18-ulasti' );
	expect( await page.evaluate( () => /İsteğin bize ulaştı/.test( document.body.innerText ) ), `${ where }: seçim ekibe istek olarak gitmedi`, page.url() );
	expect( /Luna/.test( wp( '$t = get_posts([ "post_type" => "cdl_shop_talk", "numberposts" => 1, "orderby" => "ID", "order" => "DESC" ])[0]; $said = wp_json_encode(get_post_meta($t->ID), JSON_UNESCAPED_UNICODE); wp_delete_post($t->ID, true); return $said;' ) ), `${ where }: istekte seçilen tasarım yazmıyor` );
	await context.close();
}

( async () => {
	const KEPT = [ 'codela_merkez_front', 'codela_merkez_terms', 'codela_merkez_trials', 'codela_theme_settings', 'woocommerce_enable_myaccount_registration', 'woocommerce_registration_generate_password' ], keys = KEPT.map( ( key ) => `"${ key }"` ).join( ', ' );
	const before = wp( `return array_map("get_option", [ ${ keys } ]);` );
	fs.mkdirSync( path.dirname( post ), { recursive: true } );
	fs.writeFileSync( `${ post }.txt`, '' );
	fs.writeFileSync( post, `<?php add_filter( 'pre_wp_mail', static function ( $done, $mail ) { file_put_contents( __FILE__ . '.txt', $mail['subject'] . "\\n", FILE_APPEND ); return true; }, 10, 2 );` );
	try {
		wp( 'foreach ([ "member", "notice" ] as $k) { $ids[$k] = wp_insert_post([ "post_type" => "page", "post_status" => "publish", "post_title" => "Yol " . $k, "post_content" => "Deneme metni" ]); } update_option("codela_merkez_terms", $ids); $o = get_option("codela_merkez_trials"); $o["who"] = "members"; update_option("codela_merkez_trials", $o); $f = (array) get_option("codela_merkez_front"); $f["who"] = "all"; update_option("codela_merkez_front", $f); $t = (array) get_option("codela_theme_settings", []); update_option("codela_theme_settings", [ "site_experience" => "agency", "menu_design" => "editorial", "account_design" => "editorial", "mobile_dock_enabled" => 0 ] + $t); update_option("woocommerce_enable_myaccount_registration", "yes"); update_option("woocommerce_registration_generate_password", "no"); return true;' );
		const browser = await ( ENGINE === 'webkit' ? webkit : chromium ).launch();
		for ( const where of ( process.env.SIZE || 'telefon,kucuk,genis,istek' ).split( ',' ) ) {
			try {
				await ( where === 'istek' ? wish( browser ) : walk( browser, where ) );
			} catch ( error ) {
				found.push( `${ where }: yol yarıda kaldı — ${ String( error.message ).split( '\n' ).slice( 0, 3 ).join( ' ' ).slice( 0, 400 ) }` );
				for ( const open of browser.contexts() ) {
					const last = open.pages()[ 0 ];
					found.push( `${ where }: ekranda — ${ last ? last.url() + ' ' + await last.evaluate( () => ( document.querySelector( '.cf-scene.is-on' ) || document.body ).innerText.replace( /\s+/g, ' ' ).slice( 0, 300 ) ).catch( () => '' ) : '' }` );
					if ( SHOTS && open.pages()[ 0 ] ) {
						await open.pages()[ 0 ].screenshot( { path: path.join( SHOTS, `${ ENGINE }-${ where }-kaldi.png` ) } ).catch( () => {} );
					}
					await open.close();
				}
			}
		}
		await browser.close();
	} finally {
		fs.rmSync( post, { force: true } );
		fs.rmSync( `${ post }.txt`, { force: true } );
		wp( `require_once ABSPATH . "wp-admin/includes/user.php"; foreach (get_users([ "search" => "${ TAG }*", "search_columns" => [ "user_email" ] ]) as $u) { foreach (get_posts([ "post_type" => "cdl_shop", "author" => $u->ID, "numberposts" => -1, "post_status" => "any" ]) as $s) { if (Trials::of($s->ID)) { Trials::remove($s->ID); } wp_delete_post($s->ID, true); } wp_delete_user($u->ID); } foreach ((array) get_option("codela_merkez_terms") as $id) { wp_delete_post($id, true); } foreach ([ ${ keys } ] as $i => $key) { $old = json_decode(base64_decode("${ Buffer.from( JSON.stringify( before ) ).toString( 'base64' ) }"), true)[$i]; $old === false ? delete_option($key) : update_option($key, $old); } return true;` );
	}
	if ( found.length ) {
		found.forEach( ( text ) => console.log( process.env.GITHUB_ACTIONS ? `::error title=Açılış yolu (${ ENGINE })::${ text.replace( /%/g, '%25' ).replace( /\n/g, '%0A' ) }` : `✗ ${ text }` ) );
		process.exit( 1 );
	}
	console.log( `Açılış yolu tamam (${ ENGINE }): ${ checked } kontrol.` );
} )();
