<?php
/**
 * Tidying pages once a test has ended: the losing versions are removed and the
 * test classes taken off the kept version, so the page no longer depends on
 * this plugin at all.
 *
 * Divi 5 saves each section, row and module as a block with its settings as
 * JSON, so a version can be found by its class wherever Divi keeps it, without
 * relying on Divi's internal setting names. The original content is saved
 * first, so the change can be undone.
 *
 * @package CoyoteABTestingForDivi
 */

defined( 'ABSPATH' ) || exit;

class CABT_Winner {

	const BACKUP = '_cabt_backup';

	/**
	 * Matches one class among others, so "abt-hero-b" never matches "abt-hero-bb".
	 */
	private static function class_pattern( $class ) {
		return '/(?<![A-Za-z0-9_-])' . preg_quote( $class, '/' ) . '(?![A-Za-z0-9_-])/';
	}

	/**
	 * Pages, posts, Theme Builder templates and library items that use a test.
	 *
	 * @return WP_Post[]
	 */
	public static function find_posts( $id ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( 'abt-' . $id . '-' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off search from an admin action.
		$ids     = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_status NOT IN ('trash', 'auto-draft', 'inherit') AND post_content LIKE %s",
				$like
			)
		);
		$pattern = '/abt-' . preg_quote( $id, '/' ) . '-[a-e](?![A-Za-z0-9_-])/';
		$posts   = array();
		foreach ( $ids as $post_id ) {
			$post = get_post( (int) $post_id );
			if ( $post && preg_match( $pattern, $post->post_content ) ) {
				$posts[] = $post;
			}
		}
		return $posts;
	}

	/**
	 * Whether a block's own settings (not its children's) contain a class.
	 *
	 * @param array  $attrs The block's attributes, decoded.
	 * @param string $class Class name.
	 */
	private static function attrs_have_class( $attrs, $class ) {
		if ( empty( $attrs ) || ! is_array( $attrs ) ) {
			return false;
		}
		$found   = false;
		$pattern = self::class_pattern( $class );
		array_walk_recursive(
			$attrs,
			function ( $value ) use ( &$found, $pattern ) {
				if ( ! $found && is_string( $value ) && preg_match( $pattern, $value ) ) {
					$found = true;
				}
			}
		);
		return $found;
	}

	/**
	 * Marks a setting emptied by strip_class(), until its parent is checked.
	 */
	const EMPTIED = "\0cabt-emptied";

	/**
	 * Removes a class from every text setting of a block, tidying the spaces it
	 * leaves behind.
	 *
	 * Works on settings decoded as objects, so empty {} settings stay {} when
	 * saved again; Divi's builder expects them that way.
	 *
	 * In Divi 5 a class is added as a custom attribute (name "class", value
	 * "abt-hero-b"). When removing the test class leaves such an attribute
	 * empty, the whole attribute is removed rather than left as an empty class
	 * attribute. This works on the shape of the data, not on Divi's setting
	 * names, so other attributes (aria-label, an ID, other classes) are kept.
	 *
	 * @param mixed  $node  Settings decoded with json_decode() as objects.
	 * @param string $class Class name.
	 * @return mixed
	 */
	private static function strip_class( $node, $class ) {
		return self::tidy( self::mark( $node, self::class_pattern( $class ) ) );
	}

	/**
	 * First pass: removes the class everywhere, marking settings it empties.
	 */
	private static function mark( $node, $pattern ) {
		if ( is_string( $node ) ) {
			if ( preg_match( $pattern, $node ) ) {
				$node = trim( preg_replace( '/\s{2,}/', ' ', preg_replace( $pattern, '', $node ) ) );
				return '' === $node ? self::EMPTIED : $node;
			}
			return $node;
		}
		if ( is_array( $node ) ) {
			foreach ( $node as $key => $child ) {
				$node[ $key ] = self::mark( $child, $pattern );
			}
		} elseif ( is_object( $node ) ) {
			foreach ( get_object_vars( $node ) as $key => $child ) {
				$node->$key = self::mark( $child, $pattern );
			}
		}
		return $node;
	}

	/**
	 * Second pass: drops class attributes left empty, then clears the marks.
	 * JSON lists are PHP arrays here and objects are objects, so a list stays
	 * a list.
	 */
	private static function tidy( $node ) {
		if ( self::EMPTIED === $node ) {
			return '';
		}
		if ( is_array( $node ) ) {
			$out = array();
			foreach ( $node as $child ) {
				if ( ! self::is_emptied_class_attribute( $child ) ) {
					$out[] = self::tidy( $child );
				}
			}
			return $out;
		}
		if ( is_object( $node ) ) {
			foreach ( get_object_vars( $node ) as $key => $child ) {
				if ( self::is_emptied_class_attribute( $child ) ) {
					unset( $node->$key );
				} else {
					$node->$key = self::tidy( $child );
				}
			}
		}
		return $node;
	}

	/**
	 * A custom attribute whose only value was the test class: it names "class"
	 * and its value has just been emptied.
	 */
	private static function is_emptied_class_attribute( $item ) {
		if ( ! is_object( $item ) && ! is_array( $item ) ) {
			return false;
		}
		$emptied = false;
		$names   = false;
		foreach ( (array) $item as $value ) {
			if ( self::EMPTIED === $value ) {
				$emptied = true;
			} elseif ( is_string( $value ) && 'class' === strtolower( trim( $value ) ) ) {
				$names = true;
			}
		}
		return $emptied && $names;
	}

	/**
	 * Finds every block in a piece of content with its exact position, using the
	 * same delimiter pattern WordPress used before version 7.
	 *
	 * @return array[] Top-level blocks: name, start, end, attrs (raw JSON),
	 *                 attrs_at (position of the JSON), children.
	 */
	public static function block_tree( $content ) {
		$pattern = '/<!--\s+(?P<closer>\/)?wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)?(?P<void>\/)?-->/s';
		if ( ! preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return array(); // No blocks (or content too unusual to read): left for a person to tidy.
		}

		$root  = array( 'children' => array() );
		$stack = array( &$root );
		foreach ( $matches as $m ) {
			$start = $m[0][1];
			$end   = $start + strlen( $m[0][0] );
			$name  = ( isset( $m['namespace'][0] ) && '' !== $m['namespace'][0] ? $m['namespace'][0] : 'core/' ) . $m['name'][0];
			$raw   = isset( $m['attrs'][0] ) && -1 !== $m['attrs'][1] ? rtrim( $m['attrs'][0] ) : '';
			$at    = isset( $m['attrs'][1] ) ? $m['attrs'][1] : -1;

			if ( ! empty( $m['closer'][0] ) ) {
				if ( count( $stack ) > 1 ) {
					$top        = &$stack[ count( $stack ) - 1 ];
					$top['end'] = $end;
					unset( $top );
					array_pop( $stack );
				}
				continue;
			}
			$block                = array(
				'name'     => $name,
				'start'    => $start,
				'end'      => $end,
				'attrs'    => $raw,
				'attrs_at' => $at,
				'children' => array(),
			);
			$parent               = &$stack[ count( $stack ) - 1 ];
			$parent['children'][] = $block;
			if ( empty( $m['void'][0] ) ) {
				$stack[] = &$parent['children'][ count( $parent['children'] ) - 1 ];
			}
			unset( $parent );
		}
		return $root['children'];
	}

	/**
	 * Decides what to change, without changing anything yet.
	 *
	 * @param array[]  $blocks  From block_tree().
	 * @param string[] $losers  Classes of versions to remove.
	 * @param string   $keeper  Class of the version to keep.
	 * @param array[]  $edits   Collects array( start, end, replacement ).
	 * @param int      $removed Counts removed blocks.
	 * @param int      $kept    Counts cleaned blocks.
	 */
	private static function plan( $blocks, $losers, $keeper, &$edits, &$removed, &$kept ) {
		foreach ( $blocks as $block ) {
			$attrs = '' !== $block['attrs'] ? json_decode( $block['attrs'], true ) : array();
			foreach ( $losers as $loser ) {
				if ( self::attrs_have_class( $attrs, $loser ) ) {
					$edits[] = array( $block['start'], $block['end'], '' );
					++$removed;
					continue 2;
				}
			}
			if ( self::attrs_have_class( $attrs, $keeper ) ) {
				$object = json_decode( $block['attrs'] );
				if ( null !== $object ) {
					$json    = serialize_block_attributes( self::strip_class( $object, $keeper ) );
					$edits[] = array( $block['attrs_at'], $block['attrs_at'] + strlen( $block['attrs'] ), $json );
					++$kept;
				}
			}
			self::plan( $block['children'], $losers, $keeper, $edits, $removed, $kept );
		}
	}

	/**
	 * Cleans one piece of content. Only the losing blocks are cut out and only
	 * the kept block's own settings are rewritten; every other character of
	 * the page stays exactly as Divi saved it. Pure, so it can be tested.
	 *
	 * @param string   $content  Post content.
	 * @param string   $id       Test ID.
	 * @param string   $winner   Kept letter.
	 * @param string[] $letters  All the test's letters.
	 * @return array { content: string, removed: int, kept: int, leftover: bool }
	 */
	public static function clean_content( $content, $id, $winner, $letters ) {
		$losers = array();
		foreach ( $letters as $letter ) {
			if ( $letter !== $winner ) {
				$losers[] = CABT_Tests::variant_class( $id, $letter );
			}
		}
		$keeper  = CABT_Tests::variant_class( $id, $winner );
		$edits   = array();
		$removed = 0;
		$kept    = 0;
		self::plan( self::block_tree( $content ), $losers, $keeper, $edits, $removed, $kept );

		// Apply from the end of the page backwards, so earlier positions stay valid.
		usort(
			$edits,
			function ( $a, $b ) {
				return $b[0] - $a[0];
			}
		);
		$new = $content;
		foreach ( $edits as $edit ) {
			list( $start, $end, $replacement ) = $edit;
			if ( '' === $replacement && "\n" === substr( $new, $end, 1 ) ) {
				++$end; // Take the line break after a removed block with it.
			}
			$new = substr( $new, 0, $start ) . $replacement . substr( $new, $end );
		}

		// Anything still mentioning the test (old shortcodes, classic content)
		// needs a person to tidy it.
		$leftover = (bool) preg_match( '/abt-' . preg_quote( $id, '/' ) . '-[a-e](?![A-Za-z0-9_-])/', $new );

		return array(
			'content'  => $new,
			'removed'  => $removed,
			'kept'     => $kept,
			'leftover' => $leftover,
		);
	}

	/**
	 * Cleans every page that uses an ended test.
	 *
	 * @return array[] One row per page: post, removed, kept, leftover, saved.
	 */
	public static function apply( $id ) {
		$test = CABT_Tests::get( $id );
		if ( ! $test || 'ended' !== $test['status'] || ! $test['winner'] ) {
			return array();
		}
		$report = array();
		foreach ( self::find_posts( $id ) as $post ) {
			$result = self::clean_content( $post->post_content, $id, $test['winner'], cabt_letters( $test['variants'] ) );
			$saved  = false;
			if ( $result['content'] !== $post->post_content ) {
				$saved = self::save( $post, $result['content'], $id );
			}
			$report[] = array_merge(
				$result,
				array(
					'post'  => $post,
					'saved' => $saved,
				)
			);
		}

		$all_clean = true;
		foreach ( $report as $row ) {
			if ( $row['leftover'] ) {
				$all_clean = false;
			}
		}
		if ( $all_clean ) {
			CABT_Tests::mark_cleaned( $id );
		}
		CABT_Caches::purge_all();
		return $report;
	}

	/**
	 * Saves the cleaned content, keeping the original so it can be restored.
	 */
	private static function save( $post, $content, $id ) {
		$backups = get_post_meta( $post->ID, self::BACKUP, true );
		$backups = is_array( $backups ) ? $backups : array();
		if ( ! isset( $backups[ $id ] ) ) {
			$backups[ $id ] = $post->post_content;
			update_post_meta( $post->ID, self::BACKUP, wp_slash( $backups ) );
		}
		if ( wp_revisions_enabled( $post ) ) {
			wp_save_post_revision( $post->ID );
		}

		// Only content is removed, never added, so WordPress's HTML filter is
		// switched off for this save; it can damage Divi's saved settings.
		kses_remove_filters();
		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $content,
				)
			),
			true
		);
		kses_init();
		return ! is_wp_error( $result );
	}

	/**
	 * Puts back the content saved before a clean-up.
	 *
	 * @return int Pages restored.
	 */
	public static function restore( $id ) {
		$restored = 0;
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- rare admin action; get_posts() would skip Divi's own post types.
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::BACKUP ) );
		$posts = array_filter( array_map( 'get_post', array_map( 'intval', $ids ) ) );
		foreach ( $posts as $post ) {
			$backups = get_post_meta( $post->ID, self::BACKUP, true );
			if ( ! is_array( $backups ) || ! isset( $backups[ $id ] ) ) {
				continue;
			}
			kses_remove_filters();
			$result = wp_update_post(
				wp_slash(
					array(
						'ID'           => $post->ID,
						'post_content' => $backups[ $id ],
					)
				),
				true
			);
			kses_init();
			if ( ! is_wp_error( $result ) ) {
				unset( $backups[ $id ] );
				if ( $backups ) {
					update_post_meta( $post->ID, self::BACKUP, wp_slash( $backups ) );
				} else {
					delete_post_meta( $post->ID, self::BACKUP );
				}
				++$restored;
			}
		}
		$test = CABT_Tests::get( $id );
		if ( $test && ! empty( $test['cleaned'] ) ) {
			$test['cleaned'] = false;
			CABT_Tests::save( $test );
		}
		CABT_Caches::purge_all();
		return $restored;
	}
}
