<?php
if (!str_starts_with(home_url(),'http://127.0.0.1:8888')) { throw new RuntimeException('CI only'); }
$seed=json_decode(file_get_contents(getenv('SF_REPORT_DIR').'/seed.json'),true);
delete_post_meta($seed['media']['batch'],'_codela_sf_webp_v1');
wp_update_attachment_metadata($seed['media']['batch'],$seed['media']['batch_before_meta']);
