<?php
/**
 * Archive index page at the public path (default /cjenik/).
 *
 * @package Neuralab_Anchor_Price
 *
 * @var string $title    Page heading.
 * @var string $subtitle Line under the heading, '' for none.
 * @var string $store    Store name.
 * @var array  $sources  One entry per source, in display order: `key`, `title` and `files`
 *                       (rows with `name`, `url` and `time`, formatted).
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

// Template scope: the loop variable is local to the including method.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

?>
<!DOCTYPE html>
<html lang="hr">
	<head>
		<meta charset="UTF-8">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<meta name="robots" content="noindex">
		<title><?php echo esc_html( $title . ' - ' . $store ); ?></title>
		<style>
			body { font-family: system-ui, sans-serif; margin: 2rem auto; max-width: 60rem; padding: 0 1rem; color: #1d2327; }
			table { border-collapse: collapse; width: 100%; }
			th, td { padding: .5rem; border-bottom: 1px solid #dcdcde; text-align: left; }
			td { word-break: break-all; }
		</style>
	</head>
	<body>
		<h1><?php echo esc_html( $title . ' - ' . $store ); ?></h1>
		<?php if ( '' !== $subtitle ) : ?>
			<p><?php echo esc_html( $subtitle ); ?></p>
		<?php endif; ?>
		<?php foreach ( $sources as $source ) : ?>
			<section data-source="<?php echo esc_attr( $source['key'] ); ?>">
				<h2 id="nap-source-<?php echo esc_attr( $source['key'] ); ?>"><?php echo esc_html( $source['title'] ); ?></h2>
				<table aria-labelledby="nap-source-<?php echo esc_attr( $source['key'] ); ?>">
					<thead>
						<tr><th>Datoteka</th><th>Objavljeno</th></tr>
					</thead>
					<tbody>
						<?php foreach ( $source['files'] as $file ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( $file['url'] ); ?>"><?php echo esc_html( $file['name'] ); ?></a></td>
								<td><?php echo esc_html( $file['time'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						<?php if ( empty( $source['files'] ) ) : ?>
							<tr><td colspan="2">Još nema objavljenih cjenika.</td></tr>
						<?php endif; ?>
					</tbody>
				</table>
			</section>
		<?php endforeach; ?>
	</body>
</html>
