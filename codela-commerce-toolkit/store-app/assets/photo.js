/** Pictures from the phone: made smaller before they are sent. */
import { upload } from 'codela-panel/api';
import { icon } from 'codela-panel/ui';

/** Phone photos are far larger than a shop needs: shrinking first turns a minute of sending into seconds. A logo keeps its clear background. */
async function shrink( file, logo ) {
	try {
		const image = await createImageBitmap( file, { imageOrientation: 'from-image' } ), side = ( logo ? 1000 : 2000 ) / Math.max( image.width, image.height );
		if ( side >= 1 && file.size < 1.5e6 && /jpeg|png|webp/.test( file.type ) ) return file;
		const canvas = document.createElement( 'canvas' ), scale = Math.min( 1, side );
		canvas.width = Math.round( image.width * scale ); canvas.height = Math.round( image.height * scale );
		const paint = canvas.getContext( '2d' );
		if ( ! logo ) { paint.fillStyle = '#fff'; paint.fillRect( 0, 0, canvas.width, canvas.height ); }
		paint.drawImage( image, 0, 0, canvas.width, canvas.height );
		return await new Promise( done => canvas.toBlob( blob => done( blob || file ), logo ? 'image/png' : 'image/jpeg', .87 ) );
	} catch { return file; }
}
export async function send( file, logo = false, to = 'photos' ) {
	const small = await shrink( file, logo ), name = ( file.name || 'fotograf' ).replace( /\.[^.]*$/, '' ) || 'fotograf';
	return upload( to, 'photo', small, name + ( small.type === 'image/png' ? '.png' : small.type === 'image/webp' ? '.webp' : '.jpg' ) );
}
export const types = 'image/jpeg,image/png,image/webp,image/heic';
export const pickers = `<div class="pickers"><label class="picker">${ icon( 'image', 24 ) }Galeri<input type="file" accept="${ types }" multiple data-photos></label><label class="picker">${ icon( 'camera', 24 ) }Kamera<input type="file" accept="image/*" capture="environment" data-photos></label></div>`;
