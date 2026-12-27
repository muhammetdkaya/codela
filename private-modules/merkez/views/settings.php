<?php defined( 'ABSPATH' ) || exit; ?>
<div class="cdl-card" style="padding:20px">
	<p><?php echo esc_html( 'Merkez kendi adresinde çalışır. Müşteriler yalnız kendi mağazasını, sen hepsini görürsün.' ); ?></p>
	<p><a class="button button-primary" href="<?php echo esc_url( \Codela\Modules\Merkez\Module::url() ); ?>"><?php echo esc_html( 'Merkez’i aç' ); ?></a></p>
</div>
