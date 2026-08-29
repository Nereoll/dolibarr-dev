# dolitab v2a — Cohérence PDF — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Faire apparaître les onglets, sous-titres et sauts de page du devis dans le PDF généré, via un hook `beforePDFCreation`, sans modifier le modèle PDF tiers du client.

**Architecture :** Un hook `beforePDFCreation` (contexte `pdfgeneration`) mute `$object->lines` juste avant le rendu : regroupement des lignes sous leur onglet, `pagebreak` sur les marqueurs d'onglet à saut de page, réécriture de la description des marqueurs en bandeau HTML coloré + `product_type = 9`. Toute la logique déterministe est dans des helpers purs de `Dolitab` (testables sans Dolibarr). Aucune écriture en base : l'objet n'est muté qu'en mémoire, le temps de la génération.

**Tech Stack :** PHP 8.2, hooks Dolibarr, PHPUnit 10 (phar). Modèle PDF client : `pdf_InfraSPlus_D` (Dolibarr 23).

**Spec :** `docs/superpowers/specs/2026-08-29-dolitab-pdf-design.md`

## Global Constraints

- Ne modifier **aucun** fichier du cœur Dolibarr ni d'InfraSPack Plus. Tout vit dans `custom-modules/dolitab/`.
- Le hook ne touche **jamais** `$hookmanager->resArray` ni `$hookmanager->resprints` (InfraSPack y met logo/adresses/CGV).
- Le hook n'écrit **rien en base** : mutation de `$object->lines` en mémoire uniquement.
- FILO (`dolitab_filo`) **n'a aucun effet sur le PDF** : jamais d'inversion d'ordre.
- Ordre `rang` conservé à l'intérieur de chaque onglet.
- Les marqueurs : la description est lue par InfraSPack via `->desc` **puis** `->description` — écrire **les deux** champs.
- `$parameters['outputlangs']` est disponible dans le hook (vérifié : `pdf_InfraSPlus_D` ligne 322 `$parameters = array('file'=>…, 'object'=>…, 'outputlangs'=>$outputlangs)`).
- Contexte de hook exact : `pdfgeneration`.
- Constantes, défauts verbatim : `DOLITAB_PDF_ENABLED` = `1`, `DOLITAB_PDF_PLAIN` = `0`.
- Commits : convention `convention-git.md` (`type: résumé impératif ≤50 car`). **Les commandes de commit sont fournies pour copier-coller ; l'exécutant ne lance jamais `git commit`, il s'arrête et présente la commande.**
- Réactivation du module nécessaire après ajout du contexte `pdfgeneration` (Task 2).

**État initial :** branche `feat/dolitab-pdf` (part de `main`, identique à `main`). v1 mergée. Le conteneur tourne (`docker compose`) ; l'exécutant a accès à `docker` (sinon `sudo docker`). Node local pour rien ici (pas de JS). PHP uniquement via `docker compose exec dolibarr`.

**Faits établis par le spike (pas besoin de re-vérifier) :**
- `pdf_InfraSPlus_D` déclenche `beforePDFCreation` (ligne 324) avant la boucle de rendu, avec `&$object` + `$parameters['outputlangs']`.
- `pdf_InfraSPlus_D` gère nativement `if ($object->lines[$i+1]->pagebreak) $pdf->AddPage()` (ligne 893).
- La description est rendue par `writeHTMLCell(...)` **sans échappement** (`infraspackplus.pdf.lib.php` ~ligne 1978) → le HTML inline rend.
- `pdf_InfraSPlus_getlinedesc` lit `->desc` puis `->description` (`infraspackplus.pdf.lib.php` ligne ~2016).
- `product_type == 9` fait sauter le bloc extrafields/WVCC (`pdf_InfraSPlus_D` ligne 739).

---

## File Structure

```
custom-modules/dolitab/
├── class/dolitab.class.php             # + pdfLineOrder(), pdfSubtotalForSubtitle(), pdfMarkerHtml()  (helpers PURS)
├── class/actions_dolitab.class.php     # + beforePDFCreation()  (glue Dolibarr, appelle les helpers)
├── core/modules/modDolitab.class.php   # module_parts['hooks'] += 'pdfgeneration' ; 2 constantes dans $this->const
├── admin/setup.php                     # + 2 cases à cocher (DOLITAB_PDF_ENABLED, DOLITAB_PDF_PLAIN)
├── tests/php/DolitabTest.php           # + tests des 3 helpers PDF
├── README.md                           # + section "PDF" et checklist PDF
└── ChangeLog.md                        # + entrée 1.1.0
```

Deux tâches : (1) les helpers purs + tests, (2) le hook + descripteur + config + docs + vérif PDF manuelle.

---

## Task 1 : Helpers PDF purs dans `Dolitab`

**Files:**
- Modify: `custom-modules/dolitab/class/dolitab.class.php`
- Modify: `custom-modules/dolitab/tests/php/DolitabTest.php`

**Interfaces:**
- Consumes : `Dolitab::resolveMembership(array): array`, `Dolitab::tabList(array): array`, `Dolitab::isMarker(object): bool`, `Dolitab::isTab(object): bool`, `Dolitab::isSubtitle(object): bool`, `Dolitab::label(object): string` (tous existants v1).
- Produces :
  - `Dolitab::pdfLineOrder(array $lines): array` — nouveau tableau : lignes regroupées par onglet (ordre des marqueurs `tab` par position dans `$lines`), ordre relatif d'origine conservé à l'intérieur d'un onglet, marqueur d'onglet forcé en tête de son bloc. Lignes de `membership` 0 en fin. Si aucun onglet → `$lines` inchangé.
  - `Dolitab::pdfSubtotalForSubtitle(array $lines, int $pos): float` — somme des `total_ht` des lignes non-marqueur de `$pos+1` jusqu'au prochain marqueur (exclus).
  - `Dolitab::pdfMarkerHtml(string $type, string $label, float $subtotal, string $color, string $amountFmt, bool $plain): string` — description formatée d'un marqueur. `$type` ∈ {`tab`,`subtitle`}. `$amountFmt` = montant déjà formaté (chaîne). `$plain` true → texte brut.

- [ ] **Step 1 : Écrire les tests qui échouent**

Ajouter à la fin de la classe `DolitabTest` dans `custom-modules/dolitab/tests/php/DolitabTest.php` (avant l'accolade finale) :

```php
	public function testPdfLineOrderGroupsByTab()
	{
		// rang: onglet A(1), ligne a1(2), onglet B(3), ligne b1(4), ligne a2(5 -> fk_tab=A)
		$A = L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab'))));
		$a1 = L(array('id' => 2));
		$B = L(array('id' => 3, 'array_options' => opt(array('dolitab_type' => 'tab'))));
		$b1 = L(array('id' => 4));
		$a2 = L(array('id' => 5, 'array_options' => opt(array('dolitab_fk_tab' => 1))));
		$ordered = Dolitab::pdfLineOrder(array($A, $a1, $B, $b1, $a2));
		$this->assertSame(array(1, 2, 5, 3, 4), array_map(function ($l) { return (int) $l->id; }, $ordered));
	}

	public function testPdfLineOrderForcesTabMarkerFirst()
	{
		// le marqueur d'onglet a un rang superieur a une de ses lignes -> doit remonter en tete
		$a1 = L(array('id' => 10, 'array_options' => opt(array('dolitab_fk_tab' => 20))));
		$A = L(array('id' => 20, 'array_options' => opt(array('dolitab_type' => 'tab'))));
		$a2 = L(array('id' => 30, 'array_options' => opt(array('dolitab_fk_tab' => 20))));
		$ordered = Dolitab::pdfLineOrder(array($a1, $A, $a2));
		$this->assertSame(array(20, 10, 30), array_map(function ($l) { return (int) $l->id; }, $ordered));
	}

	public function testPdfLineOrderNoTabsUnchanged()
	{
		$lines = array(L(array('id' => 1)), L(array('id' => 2)));
		$this->assertSame($lines, Dolitab::pdfLineOrder($lines));
	}

	public function testPdfSubtotalForSubtitle()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'tab')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'subtitle')))), // pos 1
			L(array('id' => 3, 'total_ht' => 100.0)),
			L(array('id' => 4, 'total_ht' => 25.5)),
			L(array('id' => 5, 'array_options' => opt(array('dolitab_type' => 'subtitle')))), // pos 4
			L(array('id' => 6, 'total_ht' => 9.0)),
		);
		$this->assertSame(125.5, Dolitab::pdfSubtotalForSubtitle($lines, 1));
		$this->assertSame(9.0, Dolitab::pdfSubtotalForSubtitle($lines, 4));
	}

	public function testPdfSubtotalForSubtitleEmptyWhenFollowedByMarker()
	{
		$lines = array(
			L(array('id' => 1, 'array_options' => opt(array('dolitab_type' => 'subtitle')))),
			L(array('id' => 2, 'array_options' => opt(array('dolitab_type' => 'tab')))),
		);
		$this->assertSame(0.0, Dolitab::pdfSubtotalForSubtitle($lines, 0));
	}

	public function testPdfMarkerHtmlBands()
	{
		$tab = Dolitab::pdfMarkerHtml('tab', 'Fournitures', 0.0, '#C0504D', '', false);
		$this->assertStringContainsString('background-color:#C0504D', $tab);
		$this->assertStringContainsString('FOURNITURES', $tab); // majuscules
		$this->assertStringStartsWith('<div', $tab);

		$sub = Dolitab::pdfMarkerHtml('subtitle', 'Lot A', 42.0, '#9BBB59', '42,00 €', false);
		$this->assertStringContainsString('#9BBB59', $sub);
		$this->assertStringContainsString('Lot A', $sub);
		$this->assertStringContainsString('42,00', $sub);
	}

	public function testPdfMarkerHtmlPlain()
	{
		$tab = Dolitab::pdfMarkerHtml('tab', 'Pose', 0.0, '#000000', '', true);
		$this->assertStringNotContainsString('<', $tab);
		$this->assertStringContainsString('POSE', $tab);

		$sub = Dolitab::pdfMarkerHtml('subtitle', 'Lot B', 10.0, '#000000', '10,00 €', true);
		$this->assertStringNotContainsString('<', $sub);
		$this->assertStringContainsString('Lot B', $sub);
		$this->assertStringContainsString('10,00', $sub);
	}

	public function testPdfMarkerHtmlEscapesLabel()
	{
		$out = Dolitab::pdfMarkerHtml('subtitle', 'A & <b>B</b>', 0.0, '#111111', '', false);
		$this->assertStringNotContainsString('<b>B</b>', $out);
	}
```

- [ ] **Step 2 : Lancer les tests (échec attendu)**

```bash
docker compose exec -T dolibarr php /var/www/html/custom/dolitab/tests/php/phpunit.phar --configuration /var/www/html/custom/dolitab/tests/php/phpunit.xml
```
Attendu : erreurs « Call to undefined method Dolitab::pdfLineOrder() » etc.

- [ ] **Step 3 : Implémenter les 3 helpers**

Dans `custom-modules/dolitab/class/dolitab.class.php`, ajouter ces méthodes dans la classe `Dolitab` (après `resolveMembership`, avant `buildTree` par exemple) :

```php
	/**
	 * Regroupe les lignes par onglet pour le rendu PDF : chaque onglet contigu,
	 * marqueur d'onglet en tete de son bloc, ordre relatif d'origine conserve a
	 * l'interieur. Aucune inversion (FILO sans effet sur le PDF).
	 *
	 * @param  array $lines
	 * @return array
	 */
	public static function pdfLineOrder(array $lines)
	{
		$tabIds = array();
		foreach ($lines as $l) {
			if (self::isTab($l)) {
				$tabIds[] = (int) $l->id;
			}
		}
		if (empty($tabIds)) {
			return $lines;
		}

		$membership = self::resolveMembership($lines);
		$blocks = array();
		foreach ($tabIds as $tid) {
			$blocks[$tid] = array();
		}
		$orphans = array();

		foreach ($lines as $l) {
			$owner = (int) (isset($membership[(int) $l->id]) ? $membership[(int) $l->id] : 0);
			if (isset($blocks[$owner])) {
				$blocks[$owner][] = $l;
			} else {
				$orphans[] = $l;
			}
		}

		$out = array();
		foreach ($tabIds as $tid) {
			$block = $blocks[$tid];
			// marqueur d'onglet en tete
			$marker = null;
			$rest = array();
			foreach ($block as $l) {
				if ($marker === null && self::isTab($l) && (int) $l->id === $tid) {
					$marker = $l;
				} else {
					$rest[] = $l;
				}
			}
			if ($marker !== null) {
				$out[] = $marker;
			}
			foreach ($rest as $l) {
				$out[] = $l;
			}
		}
		foreach ($orphans as $l) {
			$out[] = $l;
		}
		return $out;
	}

	/**
	 * Somme des total_ht des lignes non-marqueur situees apres le sous-titre a
	 * la position $pos, jusqu'au prochain marqueur.
	 *
	 * @param  array $lines
	 * @param  int   $pos
	 * @return float
	 */
	public static function pdfSubtotalForSubtitle(array $lines, $pos)
	{
		$sum = 0.0;
		$n = count($lines);
		for ($i = $pos + 1; $i < $n; $i++) {
			if (self::isMarker($lines[$i])) {
				break;
			}
			$sum += (float) (isset($lines[$i]->total_ht) ? $lines[$i]->total_ht : 0);
		}
		return $sum;
	}

	/**
	 * Description formatee d'un marqueur pour le PDF.
	 *
	 * @param  string $type      'tab' | 'subtitle'
	 * @param  string $label     libelle brut
	 * @param  float  $subtotal  sous-total (sous-titre uniquement, sinon 0)
	 * @param  string $color     couleur hexa #RRGGBB
	 * @param  string $amountFmt montant deja formate (chaine), '' si absent
	 * @param  bool   $plain     true -> texte brut au lieu de HTML
	 * @return string
	 */
	public static function pdfMarkerHtml($type, $label, $subtotal, $color, $amountFmt, $plain)
	{
		$label = trim((string) $label);
		if (!self::isValidHexColor($color)) {
			$color = '#4F81BD';
		}
		if ($type === self::TYPE_TAB) {
			$text = self::mbStrtoupper($label);
			if ($plain) {
				return '=====  '.$text.'  =====';
			}
			return '<div style="background-color:'.$color.';color:#FFFFFF;font-weight:bold;font-size:11px;padding:2px 4px;">'
				.self::escape($text).'</div>';
		}
		// subtitle
		$suffix = ($amountFmt !== '') ? '   —   '.$amountFmt : '';
		if ($plain) {
			return '> '.$label.$suffix;
		}
		return '<div style="color:'.$color.';font-weight:bold;font-style:italic;border-bottom:0.5px solid '.$color.';">'
			.self::escape($label).($amountFmt !== '' ? ' &nbsp;—&nbsp; '.self::escape($amountFmt) : '').'</div>';
	}

	/** Echappe pour insertion dans le HTML inline TCPDF. */
	private static function escape($s)
	{
		return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
	}

	/** mb_strtoupper si dispo, sinon strtoupper. */
	private static function mbStrtoupper($s)
	{
		return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
	}
```

- [ ] **Step 4 : Lancer les tests (succès attendu)**

```bash
docker compose exec -T dolibarr php /var/www/html/custom/dolitab/tests/php/phpunit.phar --configuration /var/www/html/custom/dolitab/tests/php/phpunit.xml
```
Attendu : `OK (22 tests, …)` environ (14 v1 + 8 nouveaux). Corriger l'implémentation jusqu'au vert.
Note : `testPdfLineOrderNoTabsUnchanged` utilise `assertSame` sur le tableau — l'implémentation doit retourner **exactement** `$lines` (même instance) quand il n'y a pas d'onglet, d'où le `return $lines;` early.

- [ ] **Step 5 : Commit (copier-coller — ne pas exécuter)**

```bash
cd /home/caillace/dev/dolibarr/dolibarr-dev
git add custom-modules/dolitab/class/dolitab.class.php custom-modules/dolitab/tests/php/DolitabTest.php
git commit -m "feat: ajoute les helpers PDF (ordre, sous-total, bandeaux)"
```

---

## Task 2 : Hook `beforePDFCreation` + config + docs

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php`
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php`
- Modify: `custom-modules/dolitab/admin/setup.php`
- Modify: `custom-modules/dolitab/README.md`
- Modify: `custom-modules/dolitab/ChangeLog.md`

**Interfaces:**
- Consumes : `Dolitab::pdfLineOrder(array): array`, `Dolitab::pdfSubtotalForSubtitle(array, int): float`, `Dolitab::pdfMarkerHtml(string,string,float,string,string,bool): string`, `Dolitab::tabList(array): array`, `Dolitab::isTab(object): bool`, `Dolitab::isSubtitle(object): bool`, `Dolitab::isText(object): bool`, `Dolitab::dolitabType(object): ?string`, `Dolitab::lineColor(object): string`, `Dolitab::label(object): string` (tous existants après Task 1 / v1).
- Produces : `ActionsDolitab::beforePDFCreation($parameters, &$object, &$action, $hookmanager): int` — retourne toujours 0 ; mute `$object->lines` en mémoire.

- [ ] **Step 1 : Déclarer le contexte de hook et les constantes**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php` :

Remplacer :
```php
			'hooks' => array('propalcard'),
```
par :
```php
			'hooks' => array('propalcard', 'pdfgeneration'),
```

Dans le tableau `$this->const`, ajouter après la dernière entrée existante :
```php
			array('DOLITAB_PDF_ENABLED', 'chaine', '1', 'Applique la mise en forme dolitab au PDF genere', 0, 'current', 1),
			array('DOLITAB_PDF_PLAIN', 'chaine', '0', 'Marqueurs PDF en texte brut au lieu de bandeaux HTML colores', 0, 'current', 1),
```

- [ ] **Step 2 : Écrire le hook `beforePDFCreation`**

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, ajouter cette méthode dans la classe `ActionsDolitab` (à côté de `addHtmlHeader`, avant `printObjectLine` par exemple) :

```php
	/**
	 * Hook beforePDFCreation : rend le PDF coherent avec la structure en onglets.
	 * Mute $object->lines EN MEMOIRE uniquement (aucune ecriture en base).
	 * Ne touche jamais $hookmanager->resArray (utilise par InfraSPack).
	 *
	 * @param  array        $parameters  contient 'object' et 'outputlangs'
	 * @param  CommonObject $object
	 * @param  string       $action
	 * @param  HookManager  $hookmanager
	 * @return int                       toujours 0 (on n'empeche pas le rendu standard)
	 */
	public function beforePDFCreation($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs;

		if (empty($object) || empty($object->element) || $object->element !== 'propal') {
			return 0;
		}
		if (!getDolGlobalInt('DOLITAB_PDF_ENABLED', 1)) {
			return 0;
		}
		if (empty($object->lines) || !is_array($object->lines)) {
			return 0;
		}
		if (count(Dolitab::tabList($object->lines)) === 0) {
			return 0;
		}

		$outputlangs = (isset($parameters['outputlangs']) && is_object($parameters['outputlangs']))
			? $parameters['outputlangs'] : $langs;
		$plain = (bool) getDolGlobalInt('DOLITAB_PDF_PLAIN', 0);
		$defaultColor = getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#4F81BD');

		$ordered = Dolitab::pdfLineOrder($object->lines);
		$n = count($ordered);

		for ($i = 0; $i < $n; $i++) {
			$line = $ordered[$i];
			$type = Dolitab::dolitabType($line);
			if ($type === null) {
				continue;
			}

			// rendu pleine largeur pour tous les marqueurs
			$line->product_type = 9;

			if ($type === Dolitab::TYPE_TEXT) {
				continue; // description inchangee
			}

			$color = Dolitab::lineColor($line);
			if ($color === '') {
				$color = $defaultColor;
			}
			$label = Dolitab::label($line);

			if ($type === Dolitab::TYPE_TAB) {
				if (!empty(Dolitab::opt($line, 'dolitab_page_break')) && $i > 0) {
					$line->pagebreak = 1;
				}
				$desc = Dolitab::pdfMarkerHtml('tab', $label, 0.0, $color, '', $plain);
			} else { // subtitle
				$sub = Dolitab::pdfSubtotalForSubtitle($ordered, $i);
				$amount = price($sub, 0, $outputlangs, 1, -1, -1, $conf->currency);
				$desc = Dolitab::pdfMarkerHtml('subtitle', $label, $sub, $color, $amount, $plain);
			}

			// InfraSPack lit ->desc puis ->description
			$line->desc = $desc;
			$line->description = $desc;
		}

		$object->lines = $ordered;
		return 0;
	}
```

- [ ] **Step 3 : Ajouter les 2 cases dans `admin/setup.php`**

Dans `custom-modules/dolitab/admin/setup.php`, dans le tableau des paramètres (après la ligne du saut de page par défaut), ajouter :
```php
	// Traitement PDF
	print '<tr class="oddeven"><td>'.$langs->trans("DolitabPdfEnabled").'</td><td>';
	print '<input type="checkbox" name="DOLITAB_PDF_ENABLED" value="1"'.(getDolGlobalInt('DOLITAB_PDF_ENABLED', 1) ? ' checked' : '').'>';
	print '</td></tr>';

	print '<tr class="oddeven"><td>'.$langs->trans("DolitabPdfPlain").'</td><td>';
	print '<input type="checkbox" name="DOLITAB_PDF_PLAIN" value="1"'.(getDolGlobalInt('DOLITAB_PDF_PLAIN', 0) ? ' checked' : '').'>';
	print '</td></tr>';
```
Et dans le tableau `$fields` en haut du fichier (celui qui pilote l'enregistrement), ajouter :
```php
	'DOLITAB_PDF_ENABLED'   => 'bool',
	'DOLITAB_PDF_PLAIN'     => 'bool',
```
Ajouter les libellés dans `custom-modules/dolitab/langs/fr_FR/dolitab.lang` :
```
DolitabPdfEnabled=Appliquer la mise en forme dolitab au PDF
DolitabPdfPlain=Marqueurs PDF en texte brut (repli si le HTML ne rend pas)
```
et `custom-modules/dolitab/langs/en_US/dolitab.lang` :
```
DolitabPdfEnabled=Apply dolitab formatting to the generated PDF
DolitabPdfPlain=PDF markers as plain text (fallback if HTML is not rendered)
```

- [ ] **Step 4 : Réactiver le module et vérifier l'absence d'erreur PHP**

```bash
docker compose restart dolibarr
```
UI : Configuration → Modules → « Onglets de devis » → **désactiver puis réactiver** (enregistre le contexte `pdfgeneration`).
```bash
docker compose exec mariadb sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -e "SELECT value FROM llx_const WHERE name=\"MAIN_MODULE_DOLITAB_HOOKS\";"'
```
Attendu : la valeur contient `pdfgeneration`. Aucune erreur dans `docker compose logs --tail=30 dolibarr`.

- [ ] **Step 5 : Générer le PDF de test et vérifier**

Préparer `PR2608-0001` : au moins 2 onglets avec lignes, un sous-titre, une ligne texte, `dolitab_page_break` actif sur le 2ᵉ onglet. (Si besoin, l'activer en base :
```bash
docker compose exec -T dolibarr php -r '
require "/var/www/html/master.inc.php";
$p=$db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."propal WHERE ref=\"PR2608-0001\""); $po=$db->fetch_object($p);
$r=$db->query("SELECT pe.fk_object FROM ".MAIN_DB_PREFIX."propaldet_extrafields pe JOIN ".MAIN_DB_PREFIX."propaldet pd ON pd.rowid=pe.fk_object WHERE pd.fk_propal=".(int)$po->rowid." AND pe.dolitab_type=\"tab\" ORDER BY pd.rang");
$ids=array(); while($o=$db->fetch_object($r)) $ids[]=$o->fk_object;
if(isset($ids[1])) { $db->query("UPDATE ".MAIN_DB_PREFIX."propaldet_extrafields SET dolitab_page_break=1 WHERE fk_object=".$ids[1]); echo "page_break sur onglet ".$ids[1]."\n"; }
')
```

Dans l'UI, fiche `PR2608-0001` → bloc Documents → régénérer le PDF (modèle `InfraSPlus_D`). Ouvrir le PDF :

- [ ] chaque onglet démarre par un bandeau coloré pleine largeur, libellé en majuscules
- [ ] le sous-titre est en couleur avec « — Sous-total : … », cohérent avec l'écran
- [ ] le 2ᵉ onglet commence sur une nouvelle page, le 1ᵉʳ non
- [ ] la ligne texte est en pleine largeur, pas de colonnes prix/qté parasites
- [ ] une ligne rattachée tardivement à l'onglet 1 apparaît sous l'onglet 1
- [ ] FILO on puis off sur le devis → le PDF ne change pas
- [ ] `docker compose exec mariadb sh -c 'mysql … -e "UPDATE llx_const SET value=1 WHERE name=\"DOLITAB_PDF_PLAIN\";"'` puis régénérer → marqueurs en texte brut ; remettre à 0
- [ ] `UPDATE llx_const SET value=0 WHERE name="DOLITAB_PDF_ENABLED"` puis régénérer → PDF comme avant la v2a ; remettre à 1
- [ ] désactiver le module dolitab → régénérer → aucune erreur, PDF standard

Si les balises HTML ressortent en clair dans le PDF (`<div style…>` visible) : passer `DOLITAB_PDF_PLAIN` à 1 et le noter comme limite du modèle dans le README.
Logs : `docker compose logs --tail=40 dolibarr` — aucune erreur PHP pendant la génération.

- [ ] **Step 6 : Documenter**

Dans `custom-modules/dolitab/README.md`, ajouter une section après « Utilisation » :
```markdown
## PDF

Le module rend le devis PDF cohérent avec la structure en onglets (hook
`beforePDFCreation`, compatible avec le modèle du client et les modèles cœur) :

- chaque onglet devient un bandeau de section coloré (libellé en majuscules) ;
- chaque sous-titre devient une sous-section colorée avec son sous-total HT ;
- `dolitab_page_break` sur un onglet insère un saut de page avant lui (sauf le premier) ;
- les lignes d'un même onglet sont regroupées, dans leur ordre `rang` (l'inversion
  FILO de l'écran n'affecte **pas** le PDF).

Configuration (Configuration → Modules → Onglets de devis) :

| Constante             | Défaut | Rôle |
|-----------------------|--------|------|
| `DOLITAB_PDF_ENABLED` | `1`    | Active le traitement PDF |
| `DOLITAB_PDF_PLAIN`   | `0`    | Marqueurs en texte brut (repli si le modèle n'affiche pas le HTML des descriptions) |

Aucun modèle PDF n'est ajouté ni modifié. Rendu limité à la largeur de la colonne
description (pas de bande edge-to-edge, pas de colonne sous-total dédiée) — une v2b
avec modèle dédié serait nécessaire pour ça.
```

Dans `custom-modules/dolitab/ChangeLog.md`, ajouter en tête :
```markdown
## 1.1.0 - 2026-XX-XX
- PDF : onglets rendus en bandeaux de section colorés, sous-titres avec sous-total,
  sauts de page respectés, lignes regroupées par onglet (hook beforePDFCreation,
  sans modèle PDF dédié). FILO reste sans effet sur le PDF.
```

Mettre à jour le numéro de version dans `custom-modules/dolitab/core/modules/modDolitab.class.php` : `$this->version = '1.1.0';`

- [ ] **Step 7 : Commit (copier-coller)**

```bash
cd /home/caillace/dev/dolibarr/dolibarr-dev
git add custom-modules/dolitab/
git commit -m "feat: rend le PDF cohérent avec les onglets du devis"
```

---

## Self-Review

**1. Couverture de la spec**

| Élément spec | Tâche |
|---|---|
| §3 `beforePDFCreation` glue, ne touche pas resArray | T2 step 2 |
| §3 `pdfLineOrder` regroupement | T1 (helper) + T2 (appel) |
| §3 `pdfSubtotalForSubtitle` | T1 + T2 |
| §3 `pdfMarkerHtml` HTML + plain | T1 + T2 |
| §4 gardes (propal, DOLITAB_PDF_ENABLED, a des onglets) | T2 step 2 |
| §4 pagebreak sur onglet, sauf premier | T2 step 2 (`$i > 0`) |
| §4 product_type=9 sur tous les marqueurs | T2 step 2 |
| §4 label trim avant réécriture, color fallback, plain | T1 helper + T2 |
| §4 écrire `->desc` ET `->description` | T2 step 2 |
| §4 `price()` avec outputlangs | T2 step 2 |
| §5 pas d'inversion, ordre rang conservé | T1 helper (aucun array_reverse) + test |
| §6 `module_parts['hooks'] += pdfgeneration`, 2 constantes | T2 step 1 |
| §6 réactivation module | T2 step 4 |
| §7 aucune écriture base, défensif | T2 step 2 (mémoire only) + T1 (early return) |
| §8 tests PHPUnit | T1 step 1/3 |
| §8 checklist manuelle | T2 step 5 |
| §9 fichiers | T1 + T2 |
| §10 limites documentées | T2 step 6 (README) |
| §11 hypothèses (outputlangs, HTML non échappé, ->desc, type 9) | établies dans "Faits du spike" + revérifiées en T2 step 5 |

Aucun trou.

**2. Placeholders**

`## 1.1.0 - 2026-XX-XX` dans le ChangeLog : date à fixer au commit (convention du repo, cf. entrée 1.0.0 existante — `2026-08-28` y est en dur, donc mettre la date du jour). Pas de TODO de code.

**3. Cohérence des types**

- `pdfMarkerHtml(string $type, string $label, float $subtotal, string $color, string $amountFmt, bool $plain)` — même signature T1 (déf.), T1 (tests), T2 (appels : `('tab', $label, 0.0, $color, '', $plain)` et `('subtitle', $label, $sub, $color, $amount, $plain)`). Cohérent.
- `pdfLineOrder(array $lines): array` — 1 seul argument partout (pas de `$filo`). Cohérent.
- `pdfSubtotalForSubtitle(array $lines, int $pos)` — appelé T2 avec `($ordered, $i)`. Cohérent.
- `Dolitab::opt()`, `Dolitab::TYPE_TAB/TYPE_SUBTITLE/TYPE_TEXT`, `Dolitab::dolitabType()`, `Dolitab::isValidHexColor()`, `Dolitab::label()`, `Dolitab::lineColor()` — tous v1, existants.
- `$line->pagebreak`, `$line->product_type`, `$line->desc`, `$line->description` — propriétés runtime de `PropaleLigne`, lues par `pdf_InfraSPlus_D` / `pdf_InfraSPlus_getlinedesc` (spike).

---

## Execution Handoff

Plan complet et enregistré dans `docs/superpowers/plans/2026-08-29-dolitab-pdf.md`.
