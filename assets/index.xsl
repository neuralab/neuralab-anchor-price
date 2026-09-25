<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform">
	<xsl:output method="html" encoding="UTF-8" indent="yes"/>
	<xsl:template match="/cjenici">
		<html lang="hr">
			<head>
				<meta charset="UTF-8"/>
				<meta name="viewport" content="width=device-width, initial-scale=1"/>
				<meta name="robots" content="noindex"/>
				<title><xsl:value-of select="@naslov"/> - <xsl:value-of select="@trgovac"/></title>
				<style>
					body { font-family: system-ui, sans-serif; margin: 2rem auto; max-width: 60rem; padding: 0 1rem; color: #1d2327; }
					table { border-collapse: collapse; width: 100%; }
					th, td { padding: .5rem; border-bottom: 1px solid #dcdcde; text-align: left; }
					td { word-break: break-all; }
				</style>
			</head>
			<body>
				<h1><xsl:value-of select="@naslov"/> - <xsl:value-of select="@trgovac"/></h1>
				<xsl:if test="string(@podnaslov)">
					<p><xsl:value-of select="@podnaslov"/></p>
				</xsl:if>
				<table>
					<thead>
						<tr><th>Datoteka</th><th>Objavljeno</th></tr>
					</thead>
					<tbody>
						<xsl:for-each select="cjenik">
							<tr>
								<td><a href="{url}"><xsl:value-of select="naziv"/></a></td>
								<td><xsl:value-of select="translate(substring(vrijeme, 1, 16), 'T', ' ')"/></td>
							</tr>
						</xsl:for-each>
					</tbody>
				</table>
			</body>
		</html>
	</xsl:template>
</xsl:stylesheet>
