<?php
/**
 * Plugin Name:      AZUL CIMA Especialistas
 * Description:       Directorio de especialistas con buscador, filtros y tarjetas administrables desde el panel de WordPress. Shortcode: [cima_especialistas]
 * Version:           1.2.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Andreina Web Developer
 * License:           GPL-2.0-or-later
 * Text Domain:       cima-esp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CIMA_ESP_VERSION', '1.2.0' );
define( 'CIMA_ESP_URL', plugin_dir_url( __FILE__ ) );

final class CIMA_Especialistas {
	const CPT      = 'cima_especialista';
	const TAX_PAV  = 'cima_pabellon';      
	const TAX_SPEC = 'cima_especialidad';
	const VER_OPT  = 'cima_esp_ver';
	const SEARCH   = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>';

	private static $importing = false;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save_meta' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'admin_filters' ) );
		add_action( 'admin_menu', array( __CLASS__, 'import_menu' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
		add_shortcode( 'cima_especialistas', array( __CLASS__, 'shortcode' ) );

		foreach ( array( 'save_post_' . self::CPT, 'deleted_post', 'trashed_post', 'untrashed_post', 'set_object_terms' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'bump_post' ), 20 );
		}
		foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'bump_term' ), 10, 3 );
		}
	}

	/* ------------------------------------------------------------------
	 * Contenido
	 * ---------------------------------------------------------------- */

	public static function register() {
		register_post_type( self::CPT, array(
			'labels'        => array(
				'name' => 'Especialistas', 'singular_name' => 'Especialista', 'menu_name' => 'Especialistas',
				'add_new' => 'Añadir especialista', 'add_new_item' => 'Añadir especialista', 'edit_item' => 'Editar especialista',
				'new_item' => 'Nuevo especialista', 'all_items' => 'Todos los especialistas', 'search_items' => 'Buscar especialistas',
				'not_found' => 'No hay especialistas', 'not_found_in_trash' => 'No hay especialistas en la papelera',
			),
			'public'        => false,
			'show_ui'       => true,
			'menu_position' => 26,
			'menu_icon'     => 'dashicons-groups',
			'supports'      => array( 'title' ),
			'rewrite'       => false,
		) );

		// El pabellón se comparte con CIMA Servicios: lo registra quien cargue primero.
		if ( taxonomy_exists( self::TAX_PAV ) ) {
			register_taxonomy_for_object_type( self::TAX_PAV, self::CPT );
		} else {
			register_taxonomy( self::TAX_PAV, array( self::CPT ), self::tax_args( 'Pabellones', 'Pabellón' ) );
		}
		register_taxonomy( self::TAX_SPEC, array( self::CPT ), self::tax_args( 'Especialidades', 'Especialidad' ) );
	}

	private static function tax_args( $plural, $singular ) {
		return array(
			'labels'            => array(
				'name' => $plural, 'singular_name' => $singular, 'menu_name' => $plural, 'all_items' => 'Todos',
				'edit_item' => 'Editar', 'add_new_item' => 'Añadir nuevo', 'search_items' => 'Buscar', 'not_found' => 'Sin resultados',
			),
			'public'            => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'hierarchical'      => true,
			'rewrite'           => false,
		);
	}

	public static function activate() {
		self::register();
		foreach ( array( 'Azul', 'Amarillo', 'Naranja' ) as $name ) {
			if ( ! term_exists( $name, self::TAX_PAV ) ) {
				wp_insert_term( $name, self::TAX_PAV );
			}
		}
	}

	/* ------------------------------------------------------------------
	 * Campos extra
	 * ---------------------------------------------------------------- */

	public static function meta_boxes() {
		add_meta_box( 'cima_esp_box', 'Datos del especialista', array( __CLASS__, 'box' ), self::CPT, 'normal', 'high' );
	}

	public static function box( $post ) {
		wp_nonce_field( 'cima_esp_meta', 'cima_esp_nonce' );
		echo '<p>El nombre es el título de arriba. Elige <strong>Especialidad</strong> y <strong>Pabellón</strong> en las cajas de la derecha.</p>';
		printf(
			'<p><label><strong>Procedimientos / subespecialidades</strong><br><input type="text" class="widefat" name="_ep_proc" value="%s"></label><span class="description">Sepáralos con · (punto medio) o con «|». Cada uno aparece como una etiqueta en la tarjeta. Ej.: Ecocardiograma · Holter · Cateterismo</span></p>',
			esc_attr( get_post_meta( $post->ID, '_ep_proc', true ) )
		);
	}

	public static function save_meta( $post_id, $post ) {
		if ( ! isset( $_POST['cima_esp_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cima_esp_nonce'] ) ), 'cima_esp_meta' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST['_ep_proc'] ) ) {
			update_post_meta( $post_id, '_ep_proc', sanitize_text_field( wp_unslash( $_POST['_ep_proc'] ) ) );
		}
	}

	/* Filtros desplegables en el listado del panel (para encontrar rápido a alguien entre cientos). */
	public static function admin_filters( $post_type ) {
		if ( self::CPT !== $post_type ) {
			return;
		}
		foreach ( array( self::TAX_PAV, self::TAX_SPEC ) as $tax ) {
			$o = get_taxonomy( $tax );
			if ( ! $o ) {
				continue;
			}
			wp_dropdown_categories( array(
				'show_option_all' => 'Todos: ' . $o->labels->name,
				'taxonomy'        => $tax,
				'name'            => $tax,
				'orderby'         => 'name',
				'selected'        => isset( $_GET[ $tax ] ) ? sanitize_title( wp_unslash( $_GET[ $tax ] ) ) : '',
				'hierarchical'    => true,
				'hide_empty'      => false,
				'value_field'     => 'slug',
			) );
		}
	}

	/* ------------------------------------------------------------------
	 * Caché del HTML generado
	 * ---------------------------------------------------------------- */

	public static function bump_post( $post_id ) {
		if ( self::CPT === get_post_type( $post_id ) ) {
			self::bump();
		}
	}

	public static function bump_term( $term_id, $tt_id = 0, $taxonomy = '' ) {
		if ( in_array( $taxonomy, array( self::TAX_PAV, self::TAX_SPEC ), true ) ) {
			self::bump();
		}
	}

	private static function bump() {
		if ( self::$importing ) {
			return;
		}
		update_option( self::VER_OPT, (string) microtime( true ), false );
		if ( ! wp_using_ext_object_cache() ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_cima_esp_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_cima_esp_' ) . '%'
			) );
		}
	}

	/* ------------------------------------------------------------------
	 * Recursos
	 * ---------------------------------------------------------------- */

	private static function enqueue() {
		wp_enqueue_style( 'cima-esp', CIMA_ESP_URL . 'assets/css/especialistas.css', array(), CIMA_ESP_VERSION );
		wp_enqueue_script( 'cima-esp', CIMA_ESP_URL . 'assets/js/especialistas.js', array(), CIMA_ESP_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}

	public static function maybe_enqueue() {
		if ( is_singular() && has_shortcode( (string) get_post_field( 'post_content', get_queried_object_id() ), 'cima_especialistas' ) ) {
			self::enqueue();
		}
	}

	/* ------------------------------------------------------------------
	 * [cima_especialistas]
	 * ---------------------------------------------------------------- */

	public static function shortcode( $atts ) {
		$a = shortcode_atts( array(
			'placeholder'  => 'Buscar por nombre…',
			'especialidad' => 'Especialidad',
			'pabellon'     => 'Pabellón',
			'boton'        => 'Buscar',
			'limpiar'      => 'Limpiar filtros',
			'por_pagina'   => 12,
		), $atts, 'cima_especialistas' );
		self::enqueue();

		$key  = 'cima_esp_' . md5( wp_json_encode( $a ) ) . '_' . get_option( self::VER_OPT, '1' );
		$html = get_transient( $key );
		if ( false === $html ) {
			$html = self::render( $a );
			set_transient( $key, $html, 12 * HOUR_IN_SECONDS );
		}
		return $html;
	}

	/* "Pabellón Naranja" -> "Naranja" (por si el nombre del término ya trae la palabra Pabellón). */
	private static function pav_name( $name ) {
		return trim( preg_replace( '/^pabell[oó]n\s+/iu', '', (string) $name ) );
	}

	private static function terms_of( $id, $tax ) {
		$t = get_the_terms( $id, $tax );
		return ( is_array( $t ) ) ? $t : array();
	}

	private static function render( $a ) {
		$posts = get_posts( array(
			'post_type' => self::CPT, 'post_status' => 'publish', 'numberposts' => -1,
			'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true,
		) );
		$pp = max( 1, (int) $a['por_pagina'] );

		$cards = array();
		$specs = array();
		foreach ( $posts as $p ) {
			$sp = self::terms_of( $p->ID, self::TAX_SPEC );
			foreach ( $sp as $t ) {
				$specs[ $t->term_id ] = $t;
			}
			$cards[] = array( 'p' => $p, 'specs' => $sp, 'pavs' => self::terms_of( $p->ID, self::TAX_PAV ) );
		}
		uasort( $specs, function ( $x, $y ) {
			return strcmp( remove_accents( mb_strtolower( $x->name ) ), remove_accents( mb_strtolower( $y->name ) ) );
		} );
		$pavs = get_terms( array( 'taxonomy' => self::TAX_PAV, 'hide_empty' => false, 'orderby' => 'term_id' ) );
		if ( is_wp_error( $pavs ) ) {
			$pavs = array();
		}

		ob_start();
		?>
		<div class="cima-ep" data-ep="1" data-pp="<?php echo (int) $pp; ?>">
			<form class="ep-bar" role="search" novalidate>
				<div class="ep-search">
					<span class="ep-ico"><?php echo self::SEARCH; // phpcs:ignore ?></span>
					<input type="search" class="ep-input" autocomplete="off" placeholder="<?php echo esc_attr( $a['placeholder'] ); ?>" aria-label="Buscar especialista por nombre">
				</div>
				<label class="ep-selwrap">
					<span class="ep-sr">Filtrar por especialidad</span>
					<select class="ep-select ep-sel-spec">
						<option value=""><?php echo esc_html( $a['especialidad'] ); ?></option>
						<?php foreach ( $specs as $t ) : ?>
							<option value="<?php echo esc_attr( $t->slug ); ?>"><?php echo esc_html( $t->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="ep-selwrap">
					<span class="ep-sr">Filtrar por pabellón</span>
					<select class="ep-select ep-sel-pav">
						<option value=""><?php echo esc_html( $a['pabellon'] ); ?></option>
						<?php foreach ( $pavs as $t ) : ?>
							<option value="<?php echo esc_attr( $t->slug ); ?>">Pabellón <?php echo esc_html( self::pav_name( $t->name ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<button type="submit" class="ep-go"><?php echo esc_html( $a['boton'] ); ?></button>
			</form>

			<div class="ep-meta">
				<p class="ep-count" role="status" aria-live="polite"></p>
				<button type="button" class="ep-clear" hidden><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg><?php echo esc_html( $a['limpiar'] ); ?></button>
			</div>
			<ul class="ep-cards">
				<?php
				foreach ( $cards as $c ) {
					$p     = $c['p'];
					$procs = preg_split( '/\s*[·|]\s*/u', (string) get_post_meta( $p->ID, '_ep_proc', true ), -1, PREG_SPLIT_NO_EMPTY );
					$sn    = wp_list_pluck( $c['specs'], 'name' );
					$pv0   = $c['pavs'] ? $c['pavs'][0]->slug : '';
					printf(
						'<li class="ep-card" data-n="%1$s" data-s="%2$s" data-p="%3$s">',
						esc_attr( $p->post_title ),
						esc_attr( implode( ' ', wp_list_pluck( $c['specs'], 'slug' ) ) ),
						esc_attr( implode( ' ', wp_list_pluck( $c['pavs'], 'slug' ) ) )
					);
					echo '<h3 class="ep-cname">' . esc_html( $p->post_title ) . '</h3>';
					if ( $sn ) {
						echo '<p class="ep-spec' . ( $pv0 ? ' ep-t-' . esc_attr( $pv0 ) : '' ) . '">' . esc_html( implode( ', ', $sn ) ) . '</p>';
					}
					if ( $c['pavs'] ) { echo '<div class="ep-tags">'; }
					foreach ( $c['pavs'] as $t ) {
						echo '<span class="ep-badge ep-b-' . esc_attr( $t->slug ) . '">Pabellón ' . esc_html( self::pav_name( $t->name ) ) . '</span>';
					}
					if ( $c['pavs'] ) { echo '</div>'; }
					if ( $procs ) {
						echo '<p class="ep-plabel">Procedimientos</p><div class="ep-procs" role="list">';
						foreach ( $procs as $pr ) {
							echo '<span class="ep-proc" role="listitem">' . esc_html( $pr ) . '</span>';
						}
						echo '</div>';
					}
					echo '</li>';
				}
				?>
			</ul>
			<p class="ep-empty" hidden>No encontramos especialistas con esos criterios.</p>
			<div class="ep-morewrap"><button type="button" class="ep-more" hidden>Ver más</button></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------
	 * Importador CSV
	 * ---------------------------------------------------------------- */

	public static function import_menu() {
		add_submenu_page( 'edit.php?post_type=' . self::CPT, 'Importar especialistas', 'Importar CSV', 'edit_others_posts', 'cima-esp-import', array( __CLASS__, 'import_page' ) );
	}

	public static function import_page() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>Importar especialistas desde CSV</h1>';
		if ( isset( $_POST['cima_esp_import_nonce'] ) ) {
			echo self::run_import(); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<p>Prepara una hoja en Excel o Google Sheets y guárdala como <strong>CSV (UTF-8)</strong>. Primera fila con estos encabezados:</p>';
		echo '<p><code>nombre</code> · <code>especialidad</code> · <code>procedimientos</code> · <code>pabellon</code> · <code>enlace</code> (opcional)</p>';
		echo '<ul style="list-style:disc;margin-left:1.5em">';
		echo '<li>Si una persona tiene varias especialidades, procedimientos o pabellones, sepáralos con <code>|</code> en la misma celda (los procedimientos también pueden ir separados por <code> - </code>).</li>';
		echo '<li>Si el mismo nombre aparece en varias filas, se <strong>fusiona</strong> en un solo especialista (da igual si cambian tildes o mayúsculas).</li>';
		echo '<li>Si el especialista ya existe, se <strong>actualiza</strong> en vez de duplicarse. Las celdas vacías no borran información.</li>';
		echo '<li>Las fotos se asignan después, desde la ficha de cada especialista.</li></ul>';
		echo '<p><a href="' . esc_url( CIMA_ESP_URL . 'ejemplos/especialistas.csv' ) . '">Descargar un CSV de ejemplo</a></p>';
		echo '<form method="post" enctype="multipart/form-data">';
		wp_nonce_field( 'cima_esp_import', 'cima_esp_import_nonce' );
		echo '<input type="file" name="csv" accept=".csv,text/csv" required> ';
		submit_button( 'Importar', 'primary', 'submit', false );
		echo '</form></div>';
	}

	private static function key( $s ) {
		$s = remove_accents( (string) $s );
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		return trim( preg_replace( '/\s+/', ' ', $s ) );
	}

	private static function split( $v, $hyphen = false ) {
		$re   = $hyphen ? '/\s*\|\s*|\s+-\s+/' : '/\s*\|\s*/';
		$out  = array();
		foreach ( preg_split( $re, (string) $v, -1, PREG_SPLIT_NO_EMPTY ) as $x ) {
			$x = sanitize_text_field( $x );
			if ( '' === $x ) {
				continue;
			}
			if ( $hyphen && function_exists( 'mb_strtoupper' ) ) { // procedimientos: primera letra en mayúscula
				$x = mb_strtoupper( mb_substr( $x, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $x, 1, null, 'UTF-8' );
			}
			$out[] = $x;
		}
		return $out;
	}

	private static function merge_unique( array $base, array $add ) {
		foreach ( $add as $x ) {
			$k = self::key( $x );
			foreach ( $base as $y ) {
				if ( self::key( $y ) === $k ) {
					continue 2;
				}
			}
			$base[] = $x;
		}
		return $base;
	}

	private static function read_csv( $path ) {
		$raw = (string) file_get_contents( $path );
		$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$raw = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
		}
		$first = (string) strtok( $raw, "\n" );
		$delim = ',';
		$best  = substr_count( $first, ',' );
		foreach ( array( ';', "\t" ) as $d ) {
			if ( substr_count( $first, $d ) > $best ) {
				$delim = $d;
				$best  = substr_count( $first, $d );
			}
		}
		$fp = fopen( 'php://temp', 'r+' );
		fwrite( $fp, $raw );
		rewind( $fp );
		$header = fgetcsv( $fp, 0, $delim );
		if ( ! $header ) {
			return array();
		}
		$alias = array( 'name' => 'nombre', 'especialidades' => 'especialidad', 'subespecialidades' => 'procedimientos', 'procedimiento' => 'procedimientos', 'pabellones' => 'pabellon', 'url' => 'enlace' );
		$h = array();
		foreach ( $header as $c ) {
			$c   = str_replace( ' ', '_', strtolower( trim( remove_accents( (string) $c ) ) ) );
			$h[] = isset( $alias[ $c ] ) ? $alias[ $c ] : $c;
		}
		$rows = array();
		while ( ( $r = fgetcsv( $fp, 0, $delim ) ) !== false ) {
			if ( '' === trim( implode( '', $r ) ) ) {
				continue;
			}
			$row = array();
			foreach ( $h as $i => $name ) {
				$row[ $name ] = isset( $r[ $i ] ) ? trim( (string) $r[ $i ] ) : '';
			}
			$rows[] = $row;
		}
		fclose( $fp );
		return $rows;
	}

	private static function run_import() {
		$nonce = sanitize_text_field( wp_unslash( $_POST['cima_esp_import_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'cima_esp_import' ) || ! current_user_can( 'edit_others_posts' ) ) {
			return '<div class="notice notice-error"><p>La sesión expiró. Recarga e inténtalo de nuevo.</p></div>';
		}
		$file = isset( $_FILES['csv'] ) ? $_FILES['csv'] : null;
		if ( ! $file || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) || $file['size'] > 2 * MB_IN_BYTES ) {
			return '<div class="notice notice-error"><p>Archivo no válido (máximo 2 MB).</p></div>';
		}
		$rows = self::read_csv( $file['tmp_name'] );
		if ( ! $rows || ! array_key_exists( 'nombre', $rows[0] ) ) {
			return '<div class="notice notice-error"><p>No encontré la columna <code>nombre</code> en la primera fila.</p></div>';
		}

		// 1) Agrupa filas por nombre (sin tildes ni mayúsculas) y fusiona.
		$groups = array();
		$skip   = 0;
		foreach ( $rows as $r ) {
			$title = sanitize_text_field( isset( $r['nombre'] ) ? $r['nombre'] : '' );
			if ( '' === $title ) {
				$skip++;
				continue;
			}
			$k = self::key( $title );
			if ( ! isset( $groups[ $k ] ) ) {
				$groups[ $k ] = array( 'title' => $title, 'esp' => array(), 'proc' => array(), 'pav' => array(), 'url' => '', 'rows' => 0 );
			}
			$g = &$groups[ $k ];
			$g['rows']++;
			if ( self::accents( $title ) > self::accents( $g['title'] ) ) { // prefiere la variante con más tildes
				$g['title'] = $title;
			}
			$g['esp']  = self::merge_unique( $g['esp'], self::split( isset( $r['especialidad'] ) ? $r['especialidad'] : '' ) );
			$g['proc'] = self::merge_unique( $g['proc'], self::split( isset( $r['procedimientos'] ) ? $r['procedimientos'] : '', true ) );
			$g['pav']  = self::merge_unique( $g['pav'], self::split( str_replace( ',', '|', isset( $r['pabellon'] ) ? $r['pabellon'] : '' ) ) );
			if ( ! empty( $r['enlace'] ) ) {
				$g['url'] = esc_url_raw( $r['enlace'] );
			}
			unset( $g );
		}

		// 2) Existentes por nombre normalizado.
		$existing = array();
		foreach ( get_posts( array( 'post_type' => self::CPT, 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'numberposts' => -1, 'no_found_rows' => true ) ) as $p ) {
			$existing[ self::key( $p->post_title ) ] = $p->ID;
		}

		// 3) Crea o actualiza.
		@set_time_limit( 180 ); // phpcs:ignore
		self::$importing = true;
		wp_defer_term_counting( true );
		$new = 0; $upd = 0; $merged = 0; $errors = array(); $newpav = array();
		foreach ( $groups as $k => $g ) {
			$merged += max( 0, $g['rows'] - 1 );
			if ( isset( $existing[ $k ] ) ) {
				$id = $existing[ $k ];
				$upd++;
			} else {
				$id = wp_insert_post( array( 'post_type' => self::CPT, 'post_status' => 'publish', 'post_title' => $g['title'] ), true );
				if ( is_wp_error( $id ) ) {
					$errors[] = $g['title'];
					continue;
				}
				$new++;
			}
			if ( $g['esp'] ) {
				wp_set_object_terms( $id, $g['esp'], self::TAX_SPEC );
			}
			if ( $g['pav'] ) {
				foreach ( $g['pav'] as $name ) {
					if ( ! term_exists( $name, self::TAX_PAV ) ) {
						$newpav[ self::key( $name ) ] = $name;
					}
				}
				wp_set_object_terms( $id, $g['pav'], self::TAX_PAV );
			}
			if ( $g['proc'] ) {
				update_post_meta( $id, '_ep_proc', implode( ' · ', $g['proc'] ) );
			}
			if ( $g['url'] ) {
				update_post_meta( $id, '_ep_url', $g['url'] );
			}
		}
		wp_defer_term_counting( false );
		self::$importing = false;
		self::bump();

		$msg = '<div class="notice notice-success"><p>Listo. Creados: <strong>' . (int) $new . '</strong> · Actualizados: <strong>' . (int) $upd . '</strong>'
			. ' · Filas repetidas fusionadas: <strong>' . (int) $merged . '</strong> · Filas sin nombre omitidas: <strong>' . (int) $skip . '</strong></p></div>';
		if ( $newpav ) {
			$msg .= '<div class="notice notice-warning"><p>Se crearon pabellones nuevos: <strong>' . esc_html( implode( ', ', $newpav ) ) . '</strong>. Si es un error de escritura, corrígelo en el CSV y vuelve a importar.</p></div>';
		}
		if ( $errors ) {
			$msg .= '<div class="notice notice-error"><p>No se pudieron crear: ' . esc_html( implode( ', ', $errors ) ) . '</p></div>';
		}
		return $msg;
	}

	private static function accents( $s ) {
		return strlen( $s ) - strlen( remove_accents( $s ) ); // cada letra con tilde ocupa 2 bytes y pasa a 1
	}
}

register_activation_hook( __FILE__, array( 'CIMA_Especialistas', 'activate' ) );
CIMA_Especialistas::init();