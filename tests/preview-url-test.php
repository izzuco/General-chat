<?php
/**
 * Lightweight checks for URL query construction used by the MU plugin.
 * Run: php tests/preview-url-test.php
 */

function izzu_build_preview_query_args( $post_id, $post_type, $lang ) {
	$args = array(
		'elementor-preview' => (int) $post_id,
	);

	if ( 'page' === $post_type ) {
		$args['page_id'] = (int) $post_id;
	} else {
		$args['p'] = (int) $post_id;
		if ( 'post' !== $post_type ) {
			$args['post_type'] = $post_type;
		}
	}

	if ( $lang ) {
		$args['lang'] = $lang;
	}

	return $args;
}

function izzu_assert( $ok, $message ) {
	if ( ! $ok ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
	echo "OK: {$message}\n";
}

$args = izzu_build_preview_query_args( 42, 'page', 'fr' );
izzu_assert( 42 === $args['page_id'], 'pages use page_id' );
izzu_assert( 42 === $args['elementor-preview'], 'preview id matches post' );
izzu_assert( 'fr' === $args['lang'], 'polylang lang is attached' );
izzu_assert( ! isset( $args['p'] ), 'pages do not set p' );

$args = izzu_build_preview_query_args( 9, 'elementor_library', 'en' );
izzu_assert( 9 === $args['p'], 'cpt uses p' );
izzu_assert( 'elementor_library' === $args['post_type'], 'cpt post_type is set' );

echo "All tests passed.\n";
