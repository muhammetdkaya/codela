'use strict';
/**
 * codela.dev'in açılışı gerçek tarayıcıda baştan sona yürünür: taraf, tasarım, üyelik, tabela, e-posta kodu, mağaza, panel.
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

async function walk( browser, where ) {
	// The theme answers only so many questions about an address in a quarter of an hour; three walks in a row would use them up.
	wp( 'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE \'%sf_auth_lookup_%\'" ); wp_cache_flush(); return true;' );
	const [ width, height, touch ] = SIZES[ where ], still = 1100, mail = `${ TAG }-${ where }@example.test`;
	const context = await browser.newContext( { viewport: { width, height }, deviceScaleFactor: touch ? 2 : 1, isMobile: touch, hasTouch: touch, locale: 'tr-TR' } );
	const page = await context.newPage(), press = ( selector ) => ( touch ? page.locator( selector ).first().tap() : page.locator( selector ).first().click() );
	page.on( 'pageerror', ( error ) => /opt-in|transition was skipped/i.test( String( error ) ) || found.push( `${ where }: sayfa hatası — ${ String( error ).slice( 0, 300 ) }` ) );
	page.setDefaultTimeout( 20000 );

	await page.goto( `${ URL_ }/` );
	await page.waitForTimeout( still );
	await look( page, where, '01-acilis' );
	await press( '#more' );
	await page.waitForTimeout( 500 );
	await look( page, where, '00-menu' );
	expect( await page.evaluate( () => document.querySelector( '#menu' ).open && !! document.querySelector( '#menu a' ) ), `${ where }: menü açılmadı ya da boş` );
	await page.goBack();
	await page.waitForTimeout( 400 );
	expect( await page.evaluate( () => ! document.querySelector( '#menu' ).open && !! document.querySelector( '.scene.hello.on' ) ), `${ where }: geri hareketi menüyü kapatmadı` );
	await press( '[data-side=firms]' );
	await page.waitForTimeout( 1600 );
	await look( page, where, '12-kurumsal' );
	await press( '.card' );
	await page.waitForTimeout( still );
	await look( page, where, '13-ornek' );
	await page.goBack();
	await page.waitForTimeout( still );
	await page.goBack();
	await page.waitForTimeout( still );
	expect( await page.evaluate( () => !! document.querySelector( '.scene.hello.on' ) ), `${ where }: geri hareketi ilk ekrana dönmedi` );
	await press( '[data-side=shops]' );
	await page.waitForTimeout( 1600 );
	await look( page, where, '02-tasarimlar' );
	await press( '.card' );
	await page.waitForTimeout( still );
	await look( page, where, '03-tasarim' );
	await page.goBack();
	await page.waitForTimeout( still );
	expect( await page.evaluate( () => !! document.querySelector( '.scene.on .card' ) ), `${ where }: geri hareketi tasarım listesine dönmedi` );
	await press( '.card' );
	await page.waitForTimeout( still );
	await press( '.take .main' );
	await page.waitForTimeout( still );
	await look( page, where, '04-uyelik' );
	await press( '.join [data-go=mail]' );
	await page.waitForTimeout( 700 );
	await page.fill( '.mail .field', mail );
	await press( '.mail .main' );
	await page.waitForSelector( '.scene.pass.on' );
	await page.waitForTimeout( still );
	await page.fill( '.pass [name=person]', 'Yol Denemesi' );
	await page.fill( '.pass [name=password]', 'deneme-1234' );
	await look( page, where, '05-sifre' );
	await press( '.pass .main' );
	await page.waitForURL( /\/nokta\// );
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
	await page.waitForSelector( '.scene.mail.on' );
	await page.unrouteAll( { behavior: 'ignoreErrors' } );
	await page.waitForTimeout( still );
	await look( page, where, '15-cikis' );
	expect( await page.inputValue( '.mail .field' ) === mail, `${ where }: çıkınca e-posta yazılı gelmedi` );
	await press( '.mail .main' );
	await page.waitForSelector( '.scene.pass.on' );
	await page.waitForTimeout( still );
	await page.fill( '.pass [name=password]', 'deneme-1234' );
	await press( '.pass .main' );
	await page.waitForURL( /\/nokta\/$/ );
	await context.close();
}

( async () => {
	const KEPT = [ 'codela_merkez_front', 'codela_merkez_terms', 'codela_merkez_trials', 'woocommerce_enable_myaccount_registration', 'woocommerce_registration_generate_password' ], keys = KEPT.map( ( key ) => `"${ key }"` ).join( ', ' );
	const before = wp( `return array_map("get_option", [ ${ keys } ]);` );
	fs.mkdirSync( path.dirname( post ), { recursive: true } );
	fs.writeFileSync( `${ post }.txt`, '' );
	fs.writeFileSync( post, `<?php add_filter( 'pre_wp_mail', static function ( $done, $mail ) { file_put_contents( __FILE__ . '.txt', $mail['subject'] . "\\n", FILE_APPEND ); return true; }, 10, 2 );` );
	try {
		wp( 'foreach ([ "member", "notice" ] as $k) { $ids[$k] = wp_insert_post([ "post_type" => "page", "post_status" => "publish", "post_title" => "Yol " . $k, "post_content" => "Deneme metni" ]); } update_option("codela_merkez_terms", $ids); $o = get_option("codela_merkez_trials"); $o["who"] = "members"; update_option("codela_merkez_trials", $o); $f = (array) get_option("codela_merkez_front"); $f["who"] = "all"; update_option("codela_merkez_front", $f); update_option("woocommerce_enable_myaccount_registration", "yes"); update_option("woocommerce_registration_generate_password", "no"); return true;' );
		const browser = await ( ENGINE === 'webkit' ? webkit : chromium ).launch();
		for ( const where of ( process.env.SIZE || 'telefon,kucuk,genis' ).split( ',' ) ) {
			try {
				await walk( browser, where );
			} catch ( error ) {
				found.push( `${ where }: yol yarıda kaldı — ${ String( error.message ).split( '\n' ).slice( 0, 3 ).join( ' ' ).slice( 0, 400 ) }` );
				for ( const open of browser.contexts() ) {
					const last = open.pages()[ 0 ];
					found.push( `${ where }: ekranda — ${ last ? last.url() + ' ' + await last.evaluate( () => ( document.querySelector( '.scene.on' ) || document.body ).innerText.replace( /\s+/g, ' ' ).slice( 0, 300 ) ).catch( () => '' ) : '' }` );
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
