/**
 * What the modules with an outside firm bring to the app. app.js asks for their scripts (boot.parts, StoreAppConnections)
 * before the first page is drawn. Each may export:
 *   routes  its pages
 *   joins   { odeme | kargo | pazar | fatura | reklam | mesaj: data => rows } on the page Bağlantılar
 *   tools   () => lines in the menu of Siparişler
 *   adds    () => lines beside "Ürün ekle": other ways a product comes into the shop
 *   duty    { cargo | support: paths } its pages for a helper
 */
export const parts = [];
export const brought = ( what, ...given ) => parts.flatMap( part => typeof part[ what ] === 'function' ? part[ what ]( ...given ) : part[ what ] || [] );
