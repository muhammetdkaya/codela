<?php
/**
 * Test sitesi için: hazır mağazanın görsellerini GitHub yerine bu depodan verir.
 * Test makinelerinin GitHub'dan görsel indirmesi gün içinde sık sık kopuyor. Haftalık koşu bunu
 * yüklemez; gerçek indirme orada denenir. Codela dosyaları her iki yolda da özetleriyle doğrular.
 */
add_filter( 'pre_http_request', static function ( $answer, $request, $url ) {
	$file = getenv( 'CODELA_TEST_PICTURES' ) . '/' . basename( (string) $url );
	if ( false !== $answer || ! defined( 'CODELA_DEMO_IMAGES' ) || ! str_starts_with( (string) $url, CODELA_DEMO_IMAGES ) || empty( $request['filename'] ) || ! is_file( $file ) || ! copy( $file, $request['filename'] ) ) {
		return $answer;
	}
	return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => $request['filename'] ];
}, 10, 3 );
