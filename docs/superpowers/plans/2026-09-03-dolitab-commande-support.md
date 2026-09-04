# Dolitab — support des commandes (chantier 1/3) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Faire fonctionner dolitab sur les commandes (`commande`) à parité écran + PDF avec les devis (`propal`), en généralisant le code déjà organisé en traits (chantier 0), sans dupliquer de logique.

**Architecture:** Quatre petits helpers de dispatch (type d'objet supporté, module de droits, nom de table de ligne, classe de ligne) ajoutés sur la classe fine `ActionsDolitab`, consommés par les 5 traits existants. `createMarker()` simplifié via un appel `addline()` à arguments nommés (fonctionne pour les deux types sans branchement). `modDolitab.class.php` déclare le hook `ordercard` et les mêmes extrafields sur `commandedet`. Le JS évite une collision de clé `localStorage` entre un devis et une commande de même id.

**Tech Stack:** PHP 8.2 (Dolibarr 23.0.2/24.0.0), traits PHP, arguments nommés PHP 8. JavaScript vanilla, Vitest.

## Global Constraints

- `depends` dans `modDolitab.class.php` reste `array('modPropale')` — ne jamais y ajouter `modCommande` (activation automatique en cascade, effet de bord indésirable sur les sites propal-only).
- `class/dolitab.class.php` (logique pure) et `core/tpl/dolitab_marker.tpl.php` ne changent pas — déjà 100 % génériques.
- PHPUnit n'est jamais lancé par l'agent (mémoire `dont-self-run-phpunit`) — demandé à l'utilisateur en Docker à la fin. `php -l` EST exécuté par l'agent après chaque fichier modifié.
- Vitest EST exécuté par l'agent après le changement JS.
- L'agent ne commite jamais lui-même : chaque tâche se termine par une commande `git commit` en copier-coller.
- Point découvert en préparant ce plan (absent du spec) : `addHtmlHeader()` a un garde `if (strpos($context, 'propalcard') === false) { return 0; }` qui bloquerait tout le hook sur une page commande même après ajout du hook `ordercard` — à corriger dans Task 1.
- Point découvert en préparant ce plan (absent du spec) : le cache statique `$dolitabSavedLinesByPropal` (restauration des lignes après PDF) est indexé uniquement par `(int) $object->id` — même risque de collision d'id entre un devis et une commande que celui déjà identifié côté JS (localStorage). À corriger dans Task 2 avec le même principe (préfixer la clé par le type d'élément).

---

### Task 1: Helpers de dispatch + correctif du garde de contexte + `CFG.element`

**Files:**
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php`
- Modify: `custom-modules/dolitab/class/traits/actions_dolitab_assets.trait.php`

**Interfaces:**
- Produces (consommé par toutes les tâches suivantes) : `ActionsDolitab::SUPPORTED_ELEMENTS` (const, `array('propal', 'commande')`), `isSupportedElement($object): bool`, `rightsModule($object): string`, `lineTable($object): string`, `lineObject($object): PropaleLigne|OrderLine` — tous `private`, définis sur la classe `ActionsDolitab` elle-même (pas un trait).
- Produces : `CFG.element` (`'propal'`|`'commande'`) transmis au JS via `window.DOLITAB_CONFIG`.

- [ ] **Step 1: Ajouter les 4 helpers + la constante sur `ActionsDolitab`**

Dans `custom-modules/dolitab/class/actions_dolitab.class.php`, remplacer :

```php
class ActionsDolitab
{
	use ActionsDolitabAssets, ActionsDolitabPdf, ActionsDolitabRender, ActionsDolitabActions, ActionsDolitabLineOps;

	/** @var DoliDB */
	public $db;
```

par :

```php
class ActionsDolitab
{
	use ActionsDolitabAssets, ActionsDolitabPdf, ActionsDolitabRender, ActionsDolitabActions, ActionsDolitabLineOps;

	/** Types d'objet supportes par dolitab. */
	const SUPPORTED_ELEMENTS = array('propal', 'commande');

	/** @var DoliDB */
	public $db;
```

Puis, juste avant la fermeture de la classe (juste avant le `__construct` actuel, qui reste inchange), ajouter les 4 helpers. Chercher :

```php
	/**
	 * @param DoliDB $db Handler de base
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}
}
```

et remplacer par :

```php
	/**
	 * @param DoliDB $db Handler de base
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/** @param CommonObject $object @return bool */
	private function isSupportedElement($object)
	{
		return is_object($object) && isset($object->element)
			&& in_array($object->element, self::SUPPORTED_ELEMENTS, true);
	}

	/** @param CommonObject $object @return string module de droits Dolibarr ('propal'|'commande') */
	private function rightsModule($object)
	{
		return $object->element === 'commande' ? 'commande' : 'propal';
	}

	/** @param CommonObject $object @return string nom de table des lignes ('propaldet'|'commandedet') */
	private function lineTable($object)
	{
		return $object->element === 'commande' ? 'commandedet' : 'propaldet';
	}

	/**
	 * Instancie l'objet-ligne natif adapte au type de $object, pour lire/ecrire
	 * un extrafield sur une ligne EXISTANTE (setExtraField()) -- createMarker()
	 * n'utilise plus cette instanciation, voir ActionsDolitabLineOps.
	 *
	 * @param  CommonObject $object
	 * @return PropaleLigne|OrderLine
	 */
	private function lineObject($object)
	{
		if ($object->element === 'commande') {
			require_once DOL_DOCUMENT_ROOT.'/commande/class/orderline.class.php';
			return new OrderLine($this->db);
		}
		require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
		return new PropaleLigne($this->db);
	}
}
```

Run: `php -l custom-modules/dolitab/class/actions_dolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 2: Corriger le garde de contexte dans `addHtmlHeader()`**

Dans `custom-modules/dolitab/class/traits/actions_dolitab_assets.trait.php`, remplacer :

```php
		$context = isset($parameters['context']) ? $parameters['context'] : '';
		if (strpos($context, 'propalcard') === false) {
			return 0;
		}
```

par :

```php
		$context = isset($parameters['context']) ? $parameters['context'] : '';
		if (strpos($context, 'propalcard') === false && strpos($context, 'ordercard') === false) {
			return 0;
		}
```

- [ ] **Step 3: Généraliser les 2 verifications `element === 'propal'` de ce trait + ajouter `CFG.element`**

Dans le même fichier, remplacer :

```php
		// Id de la propale : globale $object si disponible, sinon parametre d'URL.
		$propalId = 0;
		if (!empty($GLOBALS['object']) && is_object($GLOBALS['object'])
			&& isset($GLOBALS['object']->element) && $GLOBALS['object']->element === 'propal') {
			$propalId = (int) $GLOBALS['object']->id;
		}
		if (!$propalId) {
			$propalId = GETPOSTINT('id');
		}
```

par :

```php
		// Id du devis/commande : globale $object si disponible, sinon parametre d'URL.
		$propalId = 0;
		$currentElement = 'propal';
		if (!empty($GLOBALS['object']) && is_object($GLOBALS['object']) && $this->isSupportedElement($GLOBALS['object'])) {
			$propalId = (int) $GLOBALS['object']->id;
			$currentElement = $GLOBALS['object']->element;
		}
		if (!$propalId) {
			$propalId = GETPOSTINT('id');
		}
```

Puis remplacer :

```php
		// Onglets + appartenance de chaque ligne, calcules server-side.
		$tabs = array();
		$membership = array();
		$subtotalMembers = array();
		if (!empty($GLOBALS['object']) && is_object($GLOBALS['object'])
			&& isset($GLOBALS['object']->element) && $GLOBALS['object']->element === 'propal'
			&& !empty($GLOBALS['object']->lines) && is_array($GLOBALS['object']->lines)) {
```

par :

```php
		// Onglets + appartenance de chaque ligne, calcules server-side.
		$tabs = array();
		$membership = array();
		$subtotalMembers = array();
		if (!empty($GLOBALS['object']) && is_object($GLOBALS['object']) && $this->isSupportedElement($GLOBALS['object'])
			&& !empty($GLOBALS['object']->lines) && is_array($GLOBALS['object']->lines)) {
```

Enfin, dans le tableau `$cfg`, ajouter la cle `'element'` juste apres `'propalId'`. Chercher :

```php
		$cfg = array(
			'propalId' => $propalId,
			'filo' => $filo,
```

et remplacer par :

```php
		$cfg = array(
			'propalId' => $propalId,
			'element' => $currentElement,
			'filo' => $filo,
```

Run: `php -l custom-modules/dolitab/class/traits/actions_dolitab_assets.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Commit**

```bash
git add custom-modules/dolitab/class/actions_dolitab.class.php custom-modules/dolitab/class/traits/actions_dolitab_assets.trait.php
git commit -m "feat: helpers de dispatch propal/commande + garde de contexte ordercard"
```

---

### Task 2: Généraliser le trait Pdf (guards + correctif de collision du cache)

**Files:**
- Modify: `custom-modules/dolitab/class/traits/actions_dolitab_pdf.trait.php`

**Interfaces:**
- Consumes: `$this->isSupportedElement($object)` (Task 1).

- [ ] **Step 1: `beforePDFCreation()` — garde + cle de cache**

Remplacer :

```php
		if (empty($object) || empty($object->element) || $object->element !== 'propal') {
			return 0;
		}
```

par :

```php
		if (!$this->isSupportedElement($object)) {
			return 0;
		}
```

Puis remplacer :

```php
		self::$dolitabSavedLinesByPropal[(int) $object->id] = $object->lines;
```

par :

```php
		self::$dolitabSavedLinesByPropal[$object->element.':'.((int) $object->id)] = $object->lines;
```

- [ ] **Step 2: `afterPDFCreation()` — garde + cle de cache**

Remplacer :

```php
		$propal = null;
		if (isset($parameters['object']) && is_object($parameters['object'])
			&& isset($parameters['object']->element) && $parameters['object']->element === 'propal') {
			$propal = $parameters['object'];
		} elseif (is_object($object) && isset($object->element) && $object->element === 'propal') {
			$propal = $object;
		}
		if ($propal === null) {
			return 0;
		}
		$pid = (int) $propal->id;
		if (isset(self::$dolitabSavedLinesByPropal[$pid])) {
			$propal->lines = self::$dolitabSavedLinesByPropal[$pid];
			unset(self::$dolitabSavedLinesByPropal[$pid]);
		}
		return 0;
```

par :

```php
		$propal = null;
		if (isset($parameters['object']) && is_object($parameters['object']) && $this->isSupportedElement($parameters['object'])) {
			$propal = $parameters['object'];
		} elseif (is_object($object) && $this->isSupportedElement($object)) {
			$propal = $object;
		}
		if ($propal === null) {
			return 0;
		}
		$cacheKey = $propal->element.':'.((int) $propal->id);
		if (isset(self::$dolitabSavedLinesByPropal[$cacheKey])) {
			$propal->lines = self::$dolitabSavedLinesByPropal[$cacheKey];
			unset(self::$dolitabSavedLinesByPropal[$cacheKey]);
		}
		return 0;
```

Run: `php -l custom-modules/dolitab/class/traits/actions_dolitab_pdf.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Commit**

```bash
git add custom-modules/dolitab/class/traits/actions_dolitab_pdf.trait.php
git commit -m "feat: generalise le trait Pdf a propal+commande, corrige la collision de cache"
```

---

### Task 3: Généraliser le trait Render

**Files:**
- Modify: `custom-modules/dolitab/class/traits/actions_dolitab_render.trait.php`

**Interfaces:**
- Consumes: `$this->isSupportedElement($object)`, `$this->rightsModule($object)` (Task 1).

- [ ] **Step 1: `printObjectLine()` — garde + droits**

Remplacer :

```php
		if (empty($object) || empty($object->element) || $object->element !== 'propal') {
			return 0;
		}
```

par :

```php
		if (!$this->isSupportedElement($object)) {
			return 0;
		}
```

Puis remplacer :

```php
		$dolitabEditable = (isset($object->statut) && $object->statut == 0) && $user->hasRight('propal', 'creer');
```

par :

```php
		$dolitabEditable = (isset($object->statut) && $object->statut == 0) && $user->hasRight($this->rightsModule($object), 'creer');
```

Run: `php -l custom-modules/dolitab/class/traits/actions_dolitab_render.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 2: Commit**

```bash
git add custom-modules/dolitab/class/traits/actions_dolitab_render.trait.php
git commit -m "feat: generalise le trait Render a propal+commande"
```

---

### Task 4: Généraliser le trait Actions

**Files:**
- Modify: `custom-modules/dolitab/class/traits/actions_dolitab_actions.trait.php`

**Interfaces:**
- Consumes: `$this->isSupportedElement($object)`, `$this->rightsModule($object)`, `$this->lineTable($object)` (Task 1). `$this->setExtraField($object, $lineid, $key, $value)` et `$this->lineRang($object, $lineid)` (nouvelles signatures, Task 5 — ce trait doit deja passer `$object` a ces deux appels, meme si Task 5 n'est pas encore executee : `php -l` ne verifie pas les signatures d'appel entre fichiers, seule l'execution le ferait, donc l'ordre Task 4 avant Task 5 est sans risque de casser `php -l`, mais laisse le code dans un etat incoherent jusqu'a la fin de Task 5 -- normal pour un plan sequentiel, ne pas s'en inquieter).

- [ ] **Step 1: Garde `element` — `doActions()` ET `formConfirm()` en une fois**

La chaîne `if (empty($object) || empty($object->element) || $object->element !== 'propal') { return 0; }`
apparaît **deux fois** dans ce fichier, identique à l'octet près (ligne
~38 dans `doActions()`, ligne ~304 dans `formConfirm()`), avec le même
remplacement voulu dans les deux cas — remplacer les **deux occurrences
en une seule opération** (`replace_all`) :

Remplacer (toutes occurrences) :

```php
		if (empty($object) || empty($object->element) || $object->element !== 'propal') {
			return 0;
		}
```

par :

```php
		if (!$this->isSupportedElement($object)) {
			return 0;
		}
```

Puis, dans `doActions()` uniquement, remplacer :

```php
		if (!$user->hasRight('propal', 'creer') || (isset($object->statut) && $object->statut != 0)) {
```

par :

```php
		if (!$user->hasRight($this->rightsModule($object), 'creer') || (isset($object->statut) && $object->statut != 0)) {
```

- [ ] **Step 2: `dolitab_renamemarker` — table dynamique**

Remplacer :

```php
				$this->db->query('UPDATE '.MAIN_DB_PREFIX."propaldet SET description='".$this->db->escape($label)."' WHERE rowid=".((int) $lineid));
```

par :

```php
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->lineTable($object)." SET description='".$this->db->escape($label)."' WHERE rowid=".((int) $lineid));
```

- [ ] **Step 3: `dolitab_setpagebreak`/`dolitab_setcollapsed`/`dolitab_setsubtotal`/`dolitab_setlineexclude`/`dolitab_setcolor` — passer `$object` a `setExtraField()`**

Remplacer respectivement (5 occurrences, une par action) :

```php
				$this->setExtraField($lineid, 'dolitab_page_break', $val);
```
```php
				$this->setExtraField($lineid, 'dolitab_collapsed', $val);
```
```php
				$this->setExtraField($lineid, 'dolitab_pdf_subtotal', $val);
```
```php
				$this->setExtraField($lineid, 'dolitab_subtotal_exclude', $val);
```
```php
				$this->setExtraField($lineid, 'dolitab_color', $color);
```

par (memes lignes, `$object` ajoute en premier argument) :

```php
				$this->setExtraField($object, $lineid, 'dolitab_page_break', $val);
```
```php
				$this->setExtraField($object, $lineid, 'dolitab_collapsed', $val);
```
```php
				$this->setExtraField($object, $lineid, 'dolitab_pdf_subtotal', $val);
```
```php
				$this->setExtraField($object, $lineid, 'dolitab_subtotal_exclude', $val);
```
```php
				$this->setExtraField($object, $lineid, 'dolitab_color', $color);
```

- [ ] **Step 4: `dolitab_edittext` — table dynamique**

Remplacer :

```php
				$this->db->query('UPDATE '.MAIN_DB_PREFIX."propaldet SET description='".$this->db->escape($html)."' WHERE rowid=".((int) $lineid));
```

par :

```php
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->lineTable($object)." SET description='".$this->db->escape($html)."' WHERE rowid=".((int) $lineid));
```

- [ ] **Step 5: `dolitab_movetab` — table dynamique + `lineRang($object, ...)`**

Remplacer :

```php
				$rangA = $this->lineRang($lineid);
				$rangB = $this->lineRang($otherId);
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.'propaldet SET rang='.((int) $rangB).' WHERE rowid='.$lineid);
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.'propaldet SET rang='.((int) $rangA).' WHERE rowid='.$otherId);
```

par :

```php
				$rangA = $this->lineRang($object, $lineid);
				$rangB = $this->lineRang($object, $otherId);
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->lineTable($object).' SET rang='.((int) $rangB).' WHERE rowid='.$lineid);
				$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->lineTable($object).' SET rang='.((int) $rangA).' WHERE rowid='.$otherId);
```

- [ ] **Step 6: `dolitab_delete` (repli d'onglet) — passer `$object` a `setExtraField()`**

Remplacer :

```php
				if ($mode === 'delete') {
					$this->deleteLine($object, $id);
				} elseif ($fallback > 0) {
					$this->setExtraField($id, 'dolitab_fk_tab', $fallback);
				} else {
					// plus aucun onglet : on detache
					$this->setExtraField($id, 'dolitab_fk_tab', '');
				}
```

par :

```php
				if ($mode === 'delete') {
					$this->deleteLine($object, $id);
				} elseif ($fallback > 0) {
					$this->setExtraField($object, $id, 'dolitab_fk_tab', $fallback);
				} else {
					// plus aucun onglet : on detache
					$this->setExtraField($object, $id, 'dolitab_fk_tab', '');
				}
```

Run: `php -l custom-modules/dolitab/class/traits/actions_dolitab_actions.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 7: Commit**

```bash
git add custom-modules/dolitab/class/traits/actions_dolitab_actions.trait.php
git commit -m "feat: generalise le trait Actions a propal+commande"
```

---

### Task 5: Réécrire le trait LineOps (simplification `createMarker`, dispatch)

**Files:**
- Modify: `custom-modules/dolitab/class/traits/actions_dolitab_lineops.trait.php`

**Interfaces:**
- Consumes: `$this->lineTable($object)`, `$this->lineObject($object)` (Task 1).
- Produces: `setExtraField($object, $lineid, $key, $value)` et `lineRang($object, $lineid)` — nouvelles signatures (le `$object` en plus est deja passe par Task 4).

- [ ] **Step 1: `createMarker()` — simplification via arguments nommes**

Remplacer :

```php
	private function createMarker(&$object, $type, $label, $fkTab = 0)
	{
		// Ligne texte : product_type 0, pas de produit, qty 1, prix 0 -> total 0.
		$res = $object->addline(
			$label,   // desc
			0,        // pu_ht
			1,        // qty
			0,        // txtva
			0, 0,     // localtax1, localtax2
			0,        // fk_product
			0,        // remise_percent
			'HT',     // price_base_type
			0,        // pu_ttc
			0,        // info_bits
			0,        // type (product_type)
			-1,       // rang (append)
			0,        // special_code
			0,        // fk_parent_line
			0, 0,     // fk_fournprice, pa_ht
			'',       // label
			'', ''    // date_start, date_end
		);

		if ($res <= 0) {
			$this->error = $object->error;
			$this->errors = $object->errors;
			return 0;
		}

		$lineid = (int) $res;

		// Ecriture des extrafields via l'API native de la ligne.
		require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
		$pline = new PropaleLigne($this->db);
		if ($pline->fetch($lineid) > 0) {
			$pline->array_options['options_dolitab_type'] = $type;
			if ($type === Dolitab::TYPE_TAB) {
				$pline->array_options['options_dolitab_color'] = getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#A9C9E3');
				$pline->array_options['options_dolitab_page_break'] = getDolGlobalInt('DOLITAB_PAGEBREAK_DEFAULT', 1) ? 1 : 0;
				$pline->array_options['options_dolitab_pdf_subtotal'] = 1;
			} else {
				if ($type === Dolitab::TYPE_SUBTITLE) {
					$pline->array_options['options_dolitab_pdf_subtotal'] = 1;
				}
				if ($fkTab > 0) {
					$pline->array_options['options_dolitab_fk_tab'] = (int) $fkTab;
				}
			}
			$pline->insertExtraFields();
		}

		$this->reloadLines($object);
		return $lineid;
	}
```

par :

```php
	private function createMarker(&$object, $type, $label, $fkTab = 0)
	{
		$arrayOptions = array('options_dolitab_type' => $type);
		if ($type === Dolitab::TYPE_TAB) {
			$arrayOptions['options_dolitab_color'] = getDolGlobalString('DOLITAB_DEFAULT_COLOR', '#A9C9E3');
			$arrayOptions['options_dolitab_page_break'] = getDolGlobalInt('DOLITAB_PAGEBREAK_DEFAULT', 1) ? 1 : 0;
			$arrayOptions['options_dolitab_pdf_subtotal'] = 1;
		} else {
			if ($type === Dolitab::TYPE_SUBTITLE) {
				$arrayOptions['options_dolitab_pdf_subtotal'] = 1;
			}
			if ($fkTab > 0) {
				$arrayOptions['options_dolitab_fk_tab'] = (int) $fkTab;
			}
		}

		// Ligne texte : product_type 0, pas de produit, qty 1, prix 0 -> total 0.
		// Arguments nommes : Propal::addline() et Commande::addline() ont un
		// ordre positionnel different mais partagent les memes noms pour tous
		// les parametres utilises ici -- un seul appel fonctionne pour les
		// deux types, extrafields inclus directement (plus besoin de
		// recharger la ligne apres coup).
		$res = $object->addline(
			desc: $label,
			pu_ht: 0,
			qty: 1,
			txtva: 0,
			fk_product: 0,
			price_base_type: 'HT',
			type: 0,
			rang: -1,
			array_options: $arrayOptions
		);

		if ($res <= 0) {
			$this->error = $object->error;
			$this->errors = $object->errors;
			return 0;
		}

		$this->reloadLines($object);
		return (int) $res;
	}
```

- [ ] **Step 2: `lineRang()` — signature + table dynamique**

Remplacer :

```php
	/**
	 * @param  int $lineid
	 * @return int rang de la ligne (0 si introuvable)
	 */
	private function lineRang($lineid)
	{
		$r = $this->db->query('SELECT rang FROM '.MAIN_DB_PREFIX.'propaldet WHERE rowid='.((int) $lineid));
		$o = $r ? $this->db->fetch_object($r) : null;
		return $o ? (int) $o->rang : 0;
	}
```

par :

```php
	/**
	 * @param  CommonObject $object
	 * @param  int          $lineid
	 * @return int rang de la ligne (0 si introuvable)
	 */
	private function lineRang($object, $lineid)
	{
		$r = $this->db->query('SELECT rang FROM '.MAIN_DB_PREFIX.$this->lineTable($object).' WHERE rowid='.((int) $lineid));
		$o = $r ? $this->db->fetch_object($r) : null;
		return $o ? (int) $o->rang : 0;
	}
```

- [ ] **Step 3: `deleteLine()` — branchement explicite**

Remplacer :

```php
	private function deleteLine(&$object, $lineid)
	{
		global $user;
		if (method_exists($object, 'deleteLine')) {
			$object->deleteLine((int) $lineid);
		} elseif (method_exists($object, 'deleteline')) {
			$object->deleteline((int) $lineid, $user);
		} else {
			$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.'propaldet WHERE rowid='.((int) $lineid));
			$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.'propaldet_extrafields WHERE fk_object='.((int) $lineid));
		}
	}
```

par :

```php
	private function deleteLine(&$object, $lineid)
	{
		global $user;
		if ($object->element === 'commande' && method_exists($object, 'deleteLine')) {
			$object->deleteLine($user, (int) $lineid);
		} elseif (method_exists($object, 'deleteLine')) {
			$object->deleteLine((int) $lineid);
		} elseif (method_exists($object, 'deleteline')) {
			$object->deleteline((int) $lineid, $user);
		} else {
			$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.$this->lineTable($object).' WHERE rowid='.((int) $lineid));
			$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.$this->lineTable($object).'_extrafields WHERE fk_object='.((int) $lineid));
		}
	}
```

- [ ] **Step 4: `setExtraField()` — signature + dispatch via `lineObject()`**

Remplacer :

```php
	/**
	 * Met a jour un extrafield d'une ligne de propale via l'API native.
	 *
	 * @param  int    $lineid
	 * @param  string $key    Nom d'extrafield sans prefixe 'options_'
	 * @param  mixed  $value
	 * @return void
	 */
	private function setExtraField($lineid, $key, $value)
	{
		require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
		$pline = new PropaleLigne($this->db);
		if ($pline->fetch((int) $lineid) > 0) {
			$pline->array_options['options_'.$key] = $value;
			$pline->insertExtraFields();
		}
	}
```

par :

```php
	/**
	 * Met a jour un extrafield d'une ligne (devis ou commande) via l'API native.
	 *
	 * @param  CommonObject $object
	 * @param  int          $lineid
	 * @param  string       $key    Nom d'extrafield sans prefixe 'options_'
	 * @param  mixed        $value
	 * @return void
	 */
	private function setExtraField($object, $lineid, $key, $value)
	{
		$pline = $this->lineObject($object);
		if ($pline->fetch((int) $lineid) > 0) {
			$pline->array_options['options_'.$key] = $value;
			$pline->insertExtraFields();
		}
	}
```

- [ ] **Step 5: `assignOrphanLinesToTab()` — passer `$object` a `setExtraField()`**

Remplacer :

```php
			$cur = (int) Dolitab::opt($l, 'dolitab_fk_tab');
			if ($cur <= 0) {
				$this->setExtraField((int) $l->id, 'dolitab_fk_tab', (int) $tabLineId);
			}
```

par :

```php
			$cur = (int) Dolitab::opt($l, 'dolitab_fk_tab');
			if ($cur <= 0) {
				$this->setExtraField($object, (int) $l->id, 'dolitab_fk_tab', (int) $tabLineId);
			}
```

Run: `php -l custom-modules/dolitab/class/traits/actions_dolitab_lineops.trait.php`
Expected: `No syntax errors detected`

- [ ] **Step 6: Vérifier PHP 8 disponible pour les arguments nommés**

Run: `php -v`
Expected: version affichée `>= 8.0.0` (déjà confirmé cette session : runtime Docker en 8.2.33 — cette étape est une simple confirmation locale avant de committer un code qui l'exige).

- [ ] **Step 7: Commit**

```bash
git add custom-modules/dolitab/class/traits/actions_dolitab_lineops.trait.php
git commit -m "feat: simplifie createMarker() via arguments nommes, generalise LineOps a propal+commande"
```

---

### Task 6: `modDolitab.class.php` — hook `ordercard` + extrafields sur `commandedet`

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php`

- [ ] **Step 1: Ajouter le hook `ordercard`**

Remplacer :

```php
			// Contextes de hook geres par le module (chargement JS/CSS via addHtmlHeader dans ce contexte)
			'hooks' => array('propalcard', 'pdfgeneration'),
```

par :

```php
			// Contextes de hook geres par le module (chargement JS/CSS via addHtmlHeader dans ce contexte)
			'hooks' => array('propalcard', 'ordercard', 'pdfgeneration'),
```

- [ ] **Step 2: Ajouter les 7 extrafields sur `commandedet`**

Remplacer :

```php
		$extrafields->addExtraField('dolitab_type', 'Dolitab - type de marqueur', 'varchar', 100, 10, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_color', 'Dolitab - couleur onglet', 'varchar', 101, 7, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_collapsed', 'Dolitab - replie', 'boolean', 102, 1, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_page_break', 'Dolitab - saut de page PDF', 'boolean', 103, 1, 'propaldet', 0, 0, '1', '', 1, '', 0);
		// Appartenance explicite d'une ligne a un onglet (rowid de la ligne-marqueur 'tab').
		$extrafields->addExtraField('dolitab_fk_tab', 'Dolitab - onglet de rattachement', 'int', 104, 11, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_pdf_subtotal', 'Dolitab - afficher le sous-total PDF', 'boolean', 105, 1, 'propaldet', 0, 0, '1', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_subtotal_exclude', 'Dolitab - exclure du sous-total', 'boolean', 106, 1, 'propaldet', 0, 0, '0', '', 1, '', 0);
```

par :

```php
		$extrafields->addExtraField('dolitab_type', 'Dolitab - type de marqueur', 'varchar', 100, 10, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_color', 'Dolitab - couleur onglet', 'varchar', 101, 7, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_collapsed', 'Dolitab - replie', 'boolean', 102, 1, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_page_break', 'Dolitab - saut de page PDF', 'boolean', 103, 1, 'propaldet', 0, 0, '1', '', 1, '', 0);
		// Appartenance explicite d'une ligne a un onglet (rowid de la ligne-marqueur 'tab').
		$extrafields->addExtraField('dolitab_fk_tab', 'Dolitab - onglet de rattachement', 'int', 104, 11, 'propaldet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_pdf_subtotal', 'Dolitab - afficher le sous-total PDF', 'boolean', 105, 1, 'propaldet', 0, 0, '1', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_subtotal_exclude', 'Dolitab - exclure du sous-total', 'boolean', 106, 1, 'propaldet', 0, 0, '0', '', 1, '', 0);

		// Memes extrafields sur commandedet -- actif uniquement si le module
		// Commande est lui-meme deja actif chez le client (depends volontairement
		// inchange, voir le spec de ce chantier : ne jamais forcer l'activation
		// d'un module metier comme effet de bord de dolitab).
		$extrafields->addExtraField('dolitab_type', 'Dolitab - type de marqueur', 'varchar', 100, 10, 'commandedet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_color', 'Dolitab - couleur onglet', 'varchar', 101, 7, 'commandedet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_collapsed', 'Dolitab - replie', 'boolean', 102, 1, 'commandedet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_page_break', 'Dolitab - saut de page PDF', 'boolean', 103, 1, 'commandedet', 0, 0, '1', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_fk_tab', 'Dolitab - onglet de rattachement', 'int', 104, 11, 'commandedet', 0, 0, '', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_pdf_subtotal', 'Dolitab - afficher le sous-total PDF', 'boolean', 105, 1, 'commandedet', 0, 0, '1', '', 1, '', 0);
		$extrafields->addExtraField('dolitab_subtotal_exclude', 'Dolitab - exclure du sous-total', 'boolean', 106, 1, 'commandedet', 0, 0, '0', '', 1, '', 0);
```

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Commit**

```bash
git add custom-modules/dolitab/core/modules/modDolitab.class.php
git commit -m "feat: declare le hook ordercard et les extrafields dolitab sur commandedet"
```

---

### Task 7: JS — éviter la collision de clé `localStorage`

**Files:**
- Modify: `custom-modules/dolitab/js/dolitab.js`
- Modify: `custom-modules/dolitab/tests/js/dolitab.test.js`

**Interfaces:**
- Consumes: `CFG.element` (Task 1, transmis par `addHtmlHeader()`).

- [ ] **Step 1: Écrire le test (doit échouer avant l'implémentation)**

Dans `custom-modules/dolitab/tests/js/dolitab.test.js`, dans le `describe('Dolitab — fonctions pures', ...)` existant, juste après le test `filoStorageKey` actuel, ajouter :

```js
	it('activeTabStorageKey/filoStorageKey distinguent propal et commande pour le meme id', () => {
		const wPropal = load(TABLE, { element: 'propal' });
		const wCommande = load(TABLE, { element: 'commande' });
		expect(wPropal.Dolitab.activeTabStorageKey(7)).not.toBe(wCommande.Dolitab.activeTabStorageKey(7));
		expect(wPropal.Dolitab.filoStorageKey(7)).not.toBe(wCommande.Dolitab.filoStorageKey(7));
	});
```

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: ce nouveau test échoue (les deux clés sont actuellement identiques, `dolitab:propal:7` dans les deux cas), les tests existants restent verts.

- [ ] **Step 2: Implémenter dans `js/dolitab.js`**

Remplacer :

```js
  function activeTabStorageKey(propalId) {
    return "dolitab:propal:" + propalId;
  }

  /* FILO : reglage d'affichage pur pour le redacteur (aucun effet sur le devis ou
	   son PDF) -> jamais persiste en base, uniquement en localStorage par devis. */
  function filoStorageKey(propalId) {
    return "dolitab:filo:" + propalId;
  }
```

par :

```js
  function activeTabStorageKey(propalId) {
    return "dolitab:" + (CFG.element || "propal") + ":" + propalId;
  }

  /* FILO : reglage d'affichage pur pour le redacteur (aucun effet sur le devis ou
	   son PDF) -> jamais persiste en base, uniquement en localStorage par devis.
	   Prefixe par CFG.element pour eviter qu'un devis et une commande de meme id
	   ne partagent la meme preference d'affichage. */
  function filoStorageKey(propalId) {
    return "dolitab:filo:" + (CFG.element || "propal") + ":" + propalId;
  }
```

- [ ] **Step 3: Lancer Vitest, tout doit être vert**

Run: `cd custom-modules/dolitab/tests/js && npx vitest run`
Expected: tous les tests passent, y compris le nouveau (le nombre exact dépend du total déjà présent — vérifier qu'aucun test n'échoue et qu'aucun n'a été perdu par rapport à avant ce chantier).

- [ ] **Step 4: Commit**

```bash
git add custom-modules/dolitab/js/dolitab.js custom-modules/dolitab/tests/js/dolitab.test.js
git commit -m "fix: distingue propal/commande dans les cles localStorage (onglet actif, FILO)"
```

---

### Task 8: Version, documentation, vérification finale

**Files:**
- Modify: `custom-modules/dolitab/core/modules/modDolitab.class.php`
- Modify: `custom-modules/dolitab/class/actions_dolitab.class.php`
- Modify: `custom-modules/dolitab/ChangeLog.md`
- Modify: `custom-modules/dolitab/README.md`
- Modify: `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`

- [ ] **Step 1: Bump de version + cache-buster**

Dans `custom-modules/dolitab/core/modules/modDolitab.class.php`, chercher `$this->version = '1.3.6';` et remplacer par `$this->version = '1.4.0';` (montée mineure : nouvelle capacité, pas juste un correctif — cohérent avec le semver déjà suivi par le module).

Le cache-buster `$v` a été déplacé dans le trait `ActionsDolitabAssets`
lors du chantier 0 (refactor), pas sur la classe fine — et n'a jamais été
rebumpé depuis (dernier changement JS avant ce chantier remonte à
`1.3.5`). Dans `custom-modules/dolitab/class/traits/actions_dolitab_assets.trait.php`,
chercher `$v = '1.3.5';` et remplacer par `$v = '1.4.0';` (JS modifié en
Task 7, le cache doit être invalidé).

Run: `php -l custom-modules/dolitab/core/modules/modDolitab.class.php && php -l custom-modules/dolitab/class/traits/actions_dolitab_assets.trait.php`
Expected: `No syntax errors detected` pour les deux fichiers.

- [ ] **Step 2: ChangeLog**

Dans `custom-modules/dolitab/ChangeLog.md`, ajouter tout en haut (avant `## 1.3.6 - 2026-09-03`) :

```markdown
## 1.4.0 - 2026-09-03
- Dolitab fonctionne désormais aussi sur les commandes (`commande`), à
  parité écran et PDF avec les devis — mêmes onglets/sous-titres/texte
  libre, mêmes bandeaux pleine largeur en PDF, actif uniquement si le
  module Commande est déjà activé sur le site (aucune activation
  automatique, aucun changement pour les sites propal-only).

```

- [ ] **Step 3: README**

Dans `custom-modules/dolitab/README.md`, ajouter une mention indiquant que le module fonctionne aussi sur les commandes si le module Commande est actif. Rechercher la description d'ouverture du module (généralement en tête de fichier, décrivant sur quel type de document dolitab s'applique) et compléter en conséquence — emplacement exact à localiser en lisant le fichier au moment de l'exécution.

- [ ] **Step 4: Retour client**

Dans `docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`, section `## Chantier non scopé — support des commandes`, mettre à jour le statut pour indiquer que ce chantier 1 (généralisation + activation) est livré, tout en rappelant que le chantier 2 (vérification de la conversion devis→commande) reste à faire séparément.

- [ ] **Step 5: PHPUnit (à faire lancer par l'utilisateur en Docker)**

Demander à l'utilisateur de lancer la suite PHPUnit complète et de
confirmer qu'elle reste intégralement verte (`class/dolitab.class.php`
n'a pas changé, aucun nouveau test PHPUnit n'était nécessaire).

- [ ] **Step 6: Vérification manuelle Docker**

Demander à l'utilisateur de vérifier, sur un site où le module Commande
est actif :
1. Ouvrir une commande brouillon → dolitab s'active normalement (barre
   d'onglets, mêmes interactions que sur un devis).
2. Ajouter un onglet, un sous-titre, un texte libre sur cette commande —
   comportement identique à un devis.
3. Glisser-déposer, replier un sous-titre, changer une couleur — identique.
4. Générer le PDF de la commande → comparer visuellement au rendu PDF
   d'un devis équivalent (bandeaux pleine largeur, sous-totaux) : doit
   être à parité.
5. Ouvrir un devis et une commande de **même numéro** (ou vérifier
   manuellement en DevTools que les clés `localStorage` diffèrent) — leurs
   préférences d'onglet actif/FILO ne doivent pas se mélanger.
6. Sur un site où le module Commande est **désactivé** (si possible à
   tester) : confirmer qu'activer/réactiver dolitab n'active pas
   automatiquement le module Commande, et que rien ne change côté devis.

Si une étape révèle un écart de rendu entre devis et commande (notamment
sur le PDF), documenter précisément ce qui diffère avant de corriger —
ne pas ajuster à l'aveugle.

- [ ] **Step 7: Commit**

```bash
git add custom-modules/dolitab/core/modules/modDolitab.class.php \
        custom-modules/dolitab/class/traits/actions_dolitab_assets.trait.php \
        custom-modules/dolitab/ChangeLog.md \
        custom-modules/dolitab/README.md \
        docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md
git commit -m "docs: version 1.4.0, support des commandes"
```
