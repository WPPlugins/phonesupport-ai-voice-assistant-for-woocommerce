<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'phonesupport_license_key' );
delete_option( 'phonesupport_widget' );
delete_option( 'phonesupport_review_dismissed' );
delete_transient( 'phonesupport_can_call' );
delete_transient( 'phonesupport_voices' );
delete_option( 'phonesupport_knowledge_auto' );
wp_clear_scheduled_hook( 'phonesupport_daily_knowledge_sync' );
