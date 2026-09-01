# Dolitab — restauration scroll/focus après ajout de sous-titre ou de texte

## Contexte

Chantier 1 du retour client du 2026-09-01 (voir
`docs/dolitab/CLIENT-FEEDBACK-2026-09-01.md`). Chaque action dolitab
(`js/dolitab.js::postAction()`) fait un vrai POST HTML via un `<form>`
créé dynamiquement et soumis (`f.submit()`) — jamais d'AJAX. Après la
réponse du serveur, le navigateur revient en haut de la page par défaut ;
rien ne restaure la position de scroll ni ne redonne le focus à l'élément
qui vient d'être créé.

Deux points client concernés :
- Ajouter une ligne de **texte libre** ramène en haut de page au lieu
  d'ouvrir directement son éditeur, prêt à taper.
- Ajouter un **sous-titre** ramène en haut de page au lieu de laisser
  l'utilisateur près du sous-titre créé, prêt à saisir le premier produit
  qui va dessous.

Un troisième point soulevé par le client ("le curseur ne revient pas dans
le champ de saisie produit après un ajout de ligne normal") a été
**explicitement écarté de ce chantier** : confirmé par l'utilisateur comme
se produisant aussi sans aucune action dolitab dans le trajet — c'est un
comportement Dolibarr natif, indépendant du module.

## Décision d'ampleur

Passage complet en AJAX de toutes les actions dolitab **écarté** : chantier
disproportionné (nouveau point d'entrée serveur JSON, gestion d'erreur
côté client, nouvelle surface à maintenir) pour un problème qui n'est pas
une question de latence perçue mais de perte de contexte visuel après un
rechargement classique. Solution retenue : **restaurer scroll/focus
après un rechargement classique**, ciblée sur les deux actions concernées.

## Mécanisme

`ActionsDolitab` est instanciée une seule fois par requête par le
hookmanager Dolibarr. `doActions()` (traite l'action, connaît l'id de la
ligne créée) s'exécute avant `addHtmlHeader()` (injecte la config JS) sur
la **même instance** — pas besoin de sessionStorage ni d'ancre d'URL pour
faire transiter l'information d'un hook à l'autre.

1. **`doActions()`** : quand `dolitab_addsubtitle` ou `dolitab_addtext`
   réussit (nouvel id de ligne `$newid > 0`), stocker sur l'instance :
   ```php
   $this->justCreatedMarker = array('type' => 'subtitle', 'lineid' => $newid);
   // ou 'type' => 'text' pour dolitab_addtext
   ```
   Nouvelle propriété d'instance sur `ActionsDolitab`, initialisée à `null`.
   Rien n'est stocké si la création échoue.

2. **`addHtmlHeader()`** : relayer cette info dans l'objet `CFG` déjà
   envoyé au JS (même mécanisme que `subtotalMembers` aujourd'hui) :
   ```php
   'justCreated' => $this->justCreatedMarker,
   ```
   `null` sur tout chargement de page normal (aucune action dolitab
   n'ayant eu lieu dans cette requête).

3. **`dolitab.js`, dans `init()`** : après la construction normale de la
   page (barre d'onglets, décoration des lignes), si `CFG.justCreated`
   est présent :
   - Retrouver la ligne via `tr.dolitab-marker[data-lineid="<lineid>"]`
     (le tab actif est déjà réactivé via localStorage à ce stade, donc la
     ligne n'est pas masquée par le filtre d'onglet).
   - `row.scrollIntoView({block: 'center'})`.
   - Si `type === 'text'` : appeler `editText(lineid)` — fonction
     **déjà existante**, elle construit l'éditeur et fait `ta.focus()`.
     Rien de nouveau à écrire pour la partie édition elle-même.
   - Si `type === 'subtitle'` : ouvrir le champ natif de recherche
     produit/service. Ce champ est un widget Select2 sur `#idprod`
     (`core/tpl/objectline_create.tpl.php`) ; Dolibarr utilise déjà ce
     pattern ailleurs sur la même page pour l'ouvrir par script :
     ```js
     if (window.jQuery && jQuery('#idprod').length) {
         jQuery('#idprod').select2('open');
     }
     ```
     Garde défensive sur la présence de jQuery/de l'élément (le champ
     n'existe pas si le devis est validé/verrouillé, par exemple).

## Périmètre

Uniquement `dolitab_addsubtitle` et `dolitab_addtext` — pas
`dolitab_addtab` (non signalé comme gênant par le client ; la barre
d'onglets est déjà visible sans scroll en haut de page, donc revenir en
haut n'y est pas perturbant).

## Erreurs et cas limites

- Échec de création (`$newid <= 0`) : `justCreatedMarker` reste `null`,
  aucun scroll/focus ne se déclenche (cohérent avec le message d'erreur
  déjà affiché par le code existant).
- Ligne introuvable dans le DOM après rechargement (ne devrait pas
  arriver) : le JS vérifie l'existence de la ligne avant d'agir, ne fait
  rien si absente.
- `#idprod` absent (devis verrouillé, formulaire non affiché) : la garde
  jQuery/longueur évite une erreur JS silencieuse.
- Un rechargement de page normal (F5, navigation directe) n'a jamais
  `justCreatedMarker` renseigné : c'est une propriété d'instance
  PHP, réinitialisée à chaque requête HTTP, jamais persistée entre deux
  requêtes.

## Tests

- **Vitest** : couvre la logique JS avec un `CFG.justCreated` simulé —
  vérifie que `editText()` est appelée pour `type: 'text'`, que
  `select2('open')` est appelée (mock jQuery) pour `type: 'subtitle'`,
  et qu'aucune des deux ne se déclenche quand `CFG.justCreated` est
  `null`/absent.
- **PHPUnit** : hors sujet — `doActions()`/`addHtmlHeader()` sont dans
  `ActionsDolitab` (I/O Dolibarr), pas dans `Dolitab` (logique pure) ;
  cohérent avec le reste du module, pas de nouveau test PHPUnit prévu ici.
- **Vérification manuelle Docker** (scroll réel, ouverture Select2) : pas
  automatisable en JSDOM, checklist de vérification manuelle dans le plan.
