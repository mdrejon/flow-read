<?php
/**
 * FlowRead uninstall.
 *
 * Generated narration audio is only deleted when the owner turned on
 * "Delete audio when FlowRead is deleted" (Voice Narrator → Security & data).
 * Downloaded voice models (uploads/flowread-voices) are a cache and are always removed.
 *
 * @package FlowRead
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete a folder and everything in it.
 *
 * @param string $flowread_root Absolute path.
 */
function flowread_uninstall_remove_dir( $flowread_root ) {
	if ( ! is_dir( $flowread_root ) ) {
		return;
	}
	$flowread_items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $flowread_root, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $flowread_items as $flowread_item ) {
		if ( $flowread_item->isDir() ) {
			@rmdir( $flowread_item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		} else {
			wp_delete_file( $flowread_item->getPathname() );
		}
	}
	@rmdir( $flowread_root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}

$flowread_uploads = wp_upload_dir( null, false );
$flowread_base    = trailingslashit( $flowread_uploads['basedir'] );

// Voice models saved on the site (re-downloadable).
flowread_uninstall_remove_dir( $flowread_base . 'flowread-voices' );

$flowread_voice = get_option( 'flowread_voicecraft', [] );

if ( is_array( $flowread_voice ) && ! empty( $flowread_voice['delete_on_uninstall'] ) ) {

	// Post meta of generated audio and editor preferences.
	delete_post_meta_by_key( '_flowread_voice' );
	delete_post_meta_by_key( '_flowread_voice_prefs' );

	// Private audio folder (encrypted files).
	flowread_uninstall_remove_dir( $flowread_base . 'flowread-private' );

	delete_option( 'flowread_voice_key' );
	delete_option( 'flowread_voice_dir' );
}
