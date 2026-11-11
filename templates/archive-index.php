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
			:root {
				--nap-text: #1d2327;
				--nap-muted: #50575e;
				--nap-line: #dcdcde;
				--nap-line-strong: #8c8f94;
				--nap-link: #2271b1;

				/* Type scale */
				--nap-fs-sm: .875rem;
				--nap-fs-base: 1rem;
				--nap-fs-lg: 1.25rem;
				--nap-fs-xl: 1.75rem;

				/* Spacing scale */
				--nap-space-1: .25rem;
				--nap-space-2: .5rem;
				--nap-space-3: .75rem;
				--nap-space-4: 1rem;
				--nap-space-8: 2rem;
				--nap-space-12: 3rem;
			}

			body {
				margin: var(--nap-space-12) auto;
				padding-inline: var(--nap-space-4);
				max-width: 60rem;
				font-family: system-ui, sans-serif;
				font-size: var(--nap-fs-base);
				line-height: 1.5;
				color: var(--nap-text);
			}

			h1 {
				margin: 0 0 var(--nap-space-2);
				font-size: var(--nap-fs-xl);
				line-height: 1.2;
			}

			h1 + p {
				margin: 0;
				color: var(--nap-muted);
			}

			section {
				margin-top: var(--nap-space-12);
			}

			h2 {
				margin: 0 0 var(--nap-space-3);
				font-size: var(--nap-fs-lg);
				line-height: 1.3;
			}

			/* Fixed layout: every table gets the same column widths, whatever its file names. */
			table {
				width: 100%;
				border-collapse: collapse;
				table-layout: fixed;
				font-size: var(--nap-fs-sm);
			}

			th,
			td {
				padding: var(--nap-space-3);
				border-bottom: 1px solid var(--nap-line);
				text-align: left;
				vertical-align: top;
			}

			th:first-child,
			td:first-child {
				padding-inline-start: 0;
				overflow-wrap: anywhere;
			}

			th:last-child,
			td:last-child {
				width: 8.5rem;
				padding-inline-end: 0;
				font-variant-numeric: tabular-nums;
			}

			th {
				border-bottom-color: var(--nap-line-strong);
				font-weight: 600;
				color: var(--nap-muted);
			}

			td[colspan] {
				color: var(--nap-muted);
			}

			a {
				color: var(--nap-link);
				text-underline-offset: .15em;
			}

			a:hover {
				text-decoration-thickness: 2px;
			}

			a:focus-visible {
				outline: 2px solid var(--nap-link);
				outline-offset: 2px;
			}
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
