<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( 'manage_options' ) ) { return; }
?>
<div class="cdl-settings-card">
    <h2><?php echo esc_html( 'Müşteri Kazanımı' ); ?></h2>
    <p><?php echo esc_html( 'Codela Growth · Özel deneysel modül' ); ?></p>
    <p><?php echo esc_html( 'Modül altyapısı hazır. Firma keşfi, analiz, API ayarları ve Brain üzerinden gönderim onayı henüz kullanılabilir değil. Bu aşamada hiçbir e-posta gönderilmez.' ); ?></p>
</div>
