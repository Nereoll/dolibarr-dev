/* dolitab.js — barre d'onglets filtrantes pour la fiche devis Dolibarr.
 *
 * Appartenance des lignes : fournie par le serveur dans DOLITAB_CONFIG.membership
 * (lineId -> lineId de l'onglet). Le JS ne fait aucune deduction de position.
 *
 * Securite : body.dolitab-active n'est posee qu'apres une init reussie ; tout le
 * CSS de masquage y est conditionne -> sans JS, ecran Dolibarr standard.
 */
(function () {
  "use strict";

  var CFG = (typeof window !== "undefined" && window.DOLITAB_CONFIG) || {};
  CFG.tabs = CFG.tabs || [];
  CFG.membership = CFG.membership || {};
  CFG.subtotalMembers = CFG.subtotalMembers || {};
  CFG.palette = CFG.palette || [];
  CFG.i18n = CFG.i18n || {};
  CFG.defaultColor = CFG.defaultColor || "#A9C9E3";
  CFG.propalId = CFG.propalId || 0;
  CFG.filo = CFG.filo || 0;

  var INFOS = "infos";

  function t(key, dflt) {
    return (CFG.i18n && CFG.i18n[key]) || dflt || key;
  }

  /* ---------------- fonctions pures (testables) ---------------- */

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

  function isValidHexColor(c) {
    return typeof c === "string" && /^#[0-9a-fA-F]{6}$/.test(c);
  }

  /* Contraste WCAG (memes formules que Dolitab::readableTextColor() cote PHP,
	   cf. class/dolitab.class.php) : choisit du texte noir ou blanc selon le
	   contraste le plus favorable sur une couleur de fond -> une couleur d'onglet
	   pastel appelle du texte noir, pas blanc. */
  function relativeLuminance(hex) {
    var h = hex.replace("#", "");
    var chans = [0, 2, 4].map(function (i) {
      var c = parseInt(h.substr(i, 2), 16) / 255;
      return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * chans[0] + 0.7152 * chans[1] + 0.0722 * chans[2];
  }

  function contrastRatio(hex1, hex2) {
    var l1 = relativeLuminance(hex1);
    var l2 = relativeLuminance(hex2);
    if (l1 < l2) {
      var tmp = l1;
      l1 = l2;
      l2 = tmp;
    }
    return (l1 + 0.05) / (l2 + 0.05);
  }

  function readableTextColor(hex) {
    if (!isValidHexColor(hex)) return "#FFFFFF";
    return contrastRatio(hex, "#FFFFFF") >= contrastRatio(hex, "#000000")
      ? "#FFFFFF"
      : "#000000";
  }

  function rowLineId(tr) {
    if (!tr) return 0;
    if (tr.getAttribute && tr.getAttribute("data-lineid")) {
      return parseInt(tr.getAttribute("data-lineid"), 10) || 0;
    }
    var m = /^row-(\d+)$/.exec(tr.id || "");
    return m ? parseInt(m[1], 10) : 0;
  }

  function rowKind(tr) {
    if (!tr || !tr.getAttribute) return "other";
    var ty = tr.getAttribute("data-dolitab-type");
    if (ty === "tab") return "tab";
    if (ty === "subtitle") return "subtitle";
    if (tr.classList && tr.classList.contains("liste_titre")) return "header";
    return "line";
  }

  /* membership : {lineId: tabLineId}. Retourne l'onglet d'une ligne (0 si inconnu). */
  function tabOf(lineId, membership) {
    return membership[lineId] || membership[String(lineId)] || 0;
  }

  function markerLabel(tr) {
    var el = tr.querySelector
      ? tr.querySelector(".dolitab-marker-title")
      : null;
    return (el ? el.textContent : tr.textContent || "")
      .replace(/\s+/g, " ")
      .trim();
  }

  function reverseWithin(container, rowEls) {
    for (var i = rowEls.length - 1; i >= 0; i--)
      container.appendChild(rowEls[i]);
  }

  /* Bornes d'un bloc sous-titre (v3) : tout ce qui suit jusqu'au prochain
	   onglet ou sous-titre -- meme regle positionnelle que le PDF/l'ecran. */
  function computeSubtitleOwnership(rows) {
    var map = {};
    var current = 0;
    rows.forEach(function (tr) {
      var kind = rowKind(tr);
      if (kind === "tab") {
        current = 0;
        return;
      }
      if (kind === "subtitle") {
        current = rowLineId(tr);
        return;
      }
      var lid = rowLineId(tr);
      if (lid && current) map[lid] = current;
    });
    return map;
  }

  function collapsedMemberRows(subtitleTr) {
    var rows = [];
    var el = subtitleTr.nextElementSibling;
    while (el) {
      var kind = rowKind(el);
      if (kind === "tab" || kind === "subtitle") break;
      rows.push(el);
      el = el.nextElementSibling;
    }
    return rows;
  }

  function applyCollapse(subtitleTr, collapsed) {
    subtitleTr.classList.toggle("dolitab-collapsed", collapsed);
    collapsedMemberRows(subtitleTr).forEach(function (tr) {
      tr.style.display = collapsed ? "none" : "";
    });
  }

  function saveCollapsePreference(lineid, collapsed) {
    if (typeof window.fetch !== "function") return;
    var f = new FormData();
    var tok = document.querySelector('input[name="token"]');
    if (tok) f.append("token", tok.value);
    f.append("action", "dolitab_setcollapsed");
    f.append("lineid", String(lineid));
    f.append("value", collapsed ? "1" : "0");
    try {
      window
        .fetch(window.location.pathname + window.location.search, {
          method: "POST",
          body: f,
          keepalive: true,
        })
        .catch(function () {});
    } catch (e) {}
  }

  function toggleCollapse(lineid) {
    var tr = document.querySelector(
      'tr.dolitab-marker[data-lineid="' + lineid + '"]',
    );
    if (!tr) return;
    var collapsed = !tr.classList.contains("dolitab-collapsed");
    applyCollapse(tr, collapsed);
    STATE.collapsedSubtitles[lineid] = collapsed ? true : undefined;
    saveCollapsePreference(lineid, collapsed);
  }

  /* ---------------- DOM ---------------- */

  function findLinesTable() {
    var marker = document.querySelector("tr.dolitab-marker");
    if (marker && marker.closest) {
      var tbl = marker.closest("table");
      if (tbl) return tbl;
    }
    return document.getElementById("tablelines");
  }

  /* Deplace les lignes natives du formulaire d'ajout (objectline_create.tpl.php,
     imprimees par Dolibarr a la fin du tableau) juste apres la ligne d'en-tete,
     pour eviter de faire defiler la page a chaque ajout sur un devis deja bien
     rempli. Deplacement de noeuds DOM EXISTANTS (insertBefore), pas une
     reconstruction via innerHTML : tous les bindings natifs deja attaches
     (Select2 sur #idprod, calcul prix/quantite...) restent intacts, ce sont
     les memes elements, juste repositionnes. */
  function moveAddLineRowsToTop(table) {
    var header = table.querySelector("tr.liste_titre");
    if (!header) return;
    var rows = table.querySelectorAll("tr.nodrag.nodrop, #trlinefordates");
    var anchor = header;
    [].forEach.call(rows, function (tr) {
      anchor.parentNode.insertBefore(tr, anchor.nextSibling);
      anchor = tr;
    });
  }

  function tableRows(table) {
    var tbody = table.tBodies && table.tBodies[0] ? table.tBodies[0] : table;
    return [].filter.call(tbody.children || [], function (el) {
      return el.tagName === "TR";
    });
  }

  /* Nombre reel de colonnes du tableau natif (varie selon la config Dolibarr :
	   unites, marges, multi-devise...) -- mesure sur la ligne d'en-tete plutot
	   que reconstitue en PHP, pour rester correct quelle que soit la config. */
  function countTableColumns(table) {
    var header = table.querySelector("tr.liste_titre");
    if (!header) return 0;
    var count = 0;
    [].forEach.call(header.children, function (cell) {
      count += parseInt(cell.getAttribute("colspan"), 10) || 1;
    });
    return count;
  }

  /* Corrige le colspan (fixe cote PHP a une valeur volontairement large) des
	   lignes-marqueurs glissables : leur cellule de contenu doit laisser
	   exactement une colonne pour la poignee de glisser-depose qui suit, sinon
	   le navigateur ne sait pas ou la placer (decalage visuel). */
  function fixDraggableMarkerColspans(rows, totalCols) {
    if (!totalCols) return;
    rows.forEach(function (tr) {
      if (!tr.classList || !tr.classList.contains("drag")) return;
      var cell = tr.querySelector("td.dolitab-marker-cell");
      if (cell)
        cell.setAttribute("colspan", String(Math.max(1, totalCols - 1)));
    });
  }

  function headerBlockEl() {
    if (headerBlockEl._c !== undefined) return headerBlockEl._c;
    headerBlockEl._c = document.querySelector(".fichecenter") || null;
    return headerBlockEl._c;
  }

  function addLineForm() {
    return (
      document.querySelector('form[name="addproduct"]') ||
      (document.querySelector("#tablelines") &&
        document.querySelector("#tablelines").closest("form")) ||
      document.querySelector("#formdolibarr") ||
      null
    );
  }

  function safeGet(k) {
    try {
      return window.localStorage.getItem(k);
    } catch (e) {
      return null;
    }
  }
  function safeSet(k, v) {
    try {
      window.localStorage.setItem(k, v);
    } catch (e) {}
  }

  /* ---------------- barre d'onglets ---------------- */

  function pill(label, value, color) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "dolitab-pill";
    b.setAttribute("data-tab", value);
    b.textContent = label;
    if (isValidHexColor(color)) {
      b.style.setProperty("--dolitab-color", color);
      b.style.setProperty("--dolitab-text", readableTextColor(color));
    }
    return b;
  }

  function toolBtn(act, lineid, glyph, title, extraClass) {
    var a = document.createElement("button");
    a.type = "button";
    a.className = "dolitab-act" + (extraClass ? " " + extraClass : "");
    a.setAttribute("data-act", act);
    a.setAttribute("data-lineid", lineid);
    a.title = title;
    a.textContent = glyph;
    return a;
  }

  /* Decore une ligne produit appartenant a un sous-titre "sous-total" actif :
	   pose la teinte de fond (si incluse) et injecte un toggle inclusion/exclusion.
	   Point d'ancrage : la cellule Total HT native Dolibarr (.linecolht), deja
	   utilisee comme reference dans les fixtures de test de ce fichier. */
  function decorateSubtotalMember(tr, lineid, member) {
    tr.classList.add("dolitab-subtotal-member");
    tr.classList.toggle("included", !!member.included);
    tr.style.setProperty("--dolitab-subtotal-bg", member.color);

    // .linecolht peut matcher plusieurs cellules numeriques (Reduc., Total HT...) :
    // on veut la DERNIERE (Total HT est la colonne la plus a droite parmi elles).
    var candidates = tr.querySelectorAll(".linecolht");
    var anchor = candidates.length
      ? candidates[candidates.length - 1]
      : tr.lastElementChild;
    if (!anchor) return;

    var btn = document.createElement("button");
    btn.type = "button";
    btn.className =
      "dolitab-act dolitab-subtotal-line-toggle" +
      (member.included ? " on" : "");
    btn.setAttribute("data-act", "lineexclude");
    btn.setAttribute("data-lineid", lineid);
    btn.title = member.included
      ? t("excludeline", "Exclure du sous-total")
      : t("includeline", "Compter dans le sous-total");
    btn.textContent = member.included ? "✓" : "—";
    anchor.insertBefore(btn, anchor.firstChild);
  }

  /* Onglet = pastille + mini-barre d'outils (visible quand l'onglet est actif). */
  function tabItem(tab) {
    var wrap = document.createElement("span");
    wrap.className = "dolitab-tab";
    wrap.setAttribute("data-tab", String(tab.lineid));
    if (isValidHexColor(tab.color)) {
      wrap.style.setProperty("--dolitab-color", tab.color);
      wrap.style.setProperty("--dolitab-text", readableTextColor(tab.color));
    }

    wrap.appendChild(
      pill(tab.label || t("newtab", "Onglet"), String(tab.lineid), tab.color),
    );

    var tools = document.createElement("span");
    tools.className = "dolitab-tabtools";
    tools.appendChild(
      toolBtn("rename", tab.lineid, "✎", t("rename", "Renommer")),
    );
    tools.appendChild(
      toolBtn("color", tab.lineid, "🎨", t("color", "Couleur")),
    );
    tools.appendChild(
      toolBtn(
        "pagebreak",
        tab.lineid,
        "✂",
        t("pagebreak", "Saut de page PDF"),
        "dolitab-pagebreak" + (tab.pageBreak ? " on" : ""),
      ),
    );
    tools.appendChild(
      toolBtn(
        "subtotal",
        tab.lineid,
        "🧮",
        tab.subtotal
          ? t("hidesubtotal", "Masquer le sous-total PDF")
          : t("showsubtotal", "Afficher le sous-total PDF"),
        "dolitab-subtotal" + (tab.subtotal ? " on" : ""),
      ),
    );
    tools.appendChild(
      toolBtn("left", tab.lineid, "◀", t("moveleft", "Deplacer a gauche")),
    );
    tools.appendChild(
      toolBtn("right", tab.lineid, "▶", t("moveright", "Deplacer a droite")),
    );
    tools.appendChild(
      toolBtn("delete", tab.lineid, "🗑", t("deletetab", "Supprimer l'onglet")),
    );
    wrap.appendChild(tools);

    return wrap;
  }

  function buildTabBar() {
    var hasTabs = CFG.tabs.length > 0;
    var bar = document.createElement("div");
    bar.className = "dolitab-tabbar";

    if (hasTabs) {
      bar.appendChild(pill("★ " + t("infos", "Infos"), INFOS, ""));
      CFG.tabs.forEach(function (tab) {
        bar.appendChild(tabItem(tab));
      });
    }

    var addTabBtn = pill("+ " + t("tab", "Onglet"), "addtab", "");
    addTabBtn.classList.add("dolitab-pill-add");
    bar.appendChild(addTabBtn);

    if (hasTabs) {
      var addSubBtn = pill("+ " + t("subtitle", "Sous-titre"), "addsub", "");
      addSubBtn.classList.add("dolitab-pill-add");
      bar.appendChild(addSubBtn);

      var addTextBtn = pill("+ " + t("text", "Texte"), "addtext", "");
      addTextBtn.classList.add("dolitab-pill-add");
      bar.appendChild(addTextBtn);

      var filo = document.createElement("button");
      filo.type = "button";
      filo.className = "dolitab-filo" + (CFG.filo ? " on" : "");
      filo.textContent = t("filo", "Affichage inverse");
      bar.appendChild(filo);
    } else {
      var hint = document.createElement("span");
      hint.className = "dolitab-hint";
      hint.textContent = t(
        "nohint",
        "Aucun onglet — cliquez « + Onglet » pour commencer.",
      );
      bar.appendChild(hint);
    }

    return bar;
  }

  /* ---------------- selection / filtrage ---------------- */

  var STATE = {
    table: null,
    rows: [],
    canon: [],
    subtitleOf: {},
    collapsedSubtitles: {},
  };

  function selectTab(tabId) {
    var isInfos = tabId === INFOS;
    var wanted = parseInt(tabId, 10);

    STATE.rows.forEach(function (tr) {
      if (rowKind(tr) === "header") {
        tr.style.display = "";
        return;
      }
      var lid = rowLineId(tr);
      // Lignes sans id (formulaire d'ajout, lignes techniques) : toujours visibles.
      if (!lid) {
        tr.style.display = isInfos ? "none" : "";
        return;
      }
      var owner = tabOf(lid, CFG.membership);
      // Ligne inconnue de la map : on ne la masque pas.
      if (!owner) {
        tr.style.display = isInfos ? "none" : "";
        return;
      }
      var subtitleOwner =
        STATE.subtitleOf[lid] || STATE.subtitleOf[String(lid)];
      var hiddenByCollapse = !!(
        subtitleOwner && STATE.collapsedSubtitles[subtitleOwner]
      );
      var show = !isInfos && owner === wanted && !hiddenByCollapse;
      tr.style.display = show ? "" : "none";
    });

    // Place la bande de l'onglet actif juste apres la ligne d'en-tete.
    if (!isInfos && STATE.table) {
      var tbody =
        STATE.table.tBodies && STATE.table.tBodies[0]
          ? STATE.table.tBodies[0]
          : STATE.table;
      var markerRow = null;
      STATE.rows.forEach(function (tr) {
        if (rowKind(tr) === "tab" && rowLineId(tr) === wanted) markerRow = tr;
      });
      if (markerRow) {
        var afterHeader = tbody.querySelector("tr.liste_titre");
        if (afterHeader && afterHeader.nextSibling !== markerRow) {
          tbody.insertBefore(markerRow, afterHeader.nextSibling);
        } else if (!afterHeader && tbody.firstChild !== markerRow) {
          tbody.insertBefore(markerRow, tbody.firstChild);
        }
      }
    }

    toggleHeaderBlock(isInfos);
    if (STATE.table) STATE.table.style.display = isInfos ? "none" : "";

    [].forEach.call(document.querySelectorAll(".dolitab-pill"), function (p) {
      p.classList.toggle(
        "active",
        p.getAttribute("data-tab") === String(tabId),
      );
    });
    [].forEach.call(document.querySelectorAll(".dolitab-tab"), function (w) {
      w.classList.toggle(
        "active",
        w.getAttribute("data-tab") === String(tabId),
      );
    });
    closeColorPopover();

    if (!isInfos) {
      safeSet(activeTabStorageKey(CFG.propalId), String(tabId));
      syncTargetTab(wanted);
      applyFilo(wanted);
    }
  }

  function currentActiveTab() {
    var a = document.querySelector(".dolitab-pill.active");
    var v = a ? a.getAttribute("data-tab") : null;
    if (v && v !== INFOS && v.indexOf("add") !== 0) return parseInt(v, 10);
    return CFG.tabs.length ? CFG.tabs[0].lineid : 0;
  }

  /* Reordonne les lignes + sous-titres de l'onglet actif, juste apres sa bande.
	   FILO on -> ordre canonique inverse ; off -> ordre canonique. Idempotent. */
  function applyFilo(tabId) {
    if (!STATE.table) return;
    var tbody =
      STATE.table.tBodies && STATE.table.tBodies[0]
        ? STATE.table.tBodies[0]
        : STATE.table;

    var seq = STATE.canon.filter(function (tr) {
      var k = rowKind(tr);
      return (
        (k === "line" || k === "subtitle") &&
        tabOf(rowLineId(tr), CFG.membership) === tabId
      );
    });
    if (seq.length < 2) return;
    if (CFG.filo) seq = seq.slice().reverse();

    var anchor = null;
    STATE.rows.forEach(function (tr) {
      if (rowKind(tr) === "tab" && rowLineId(tr) === tabId) anchor = tr;
    });
    if (!anchor) return;

    seq.forEach(function (row) {
      if (anchor.nextSibling !== row)
        tbody.insertBefore(row, anchor.nextSibling);
      anchor = row;
    });
  }

  /* ---------------- rattachement des nouvelles lignes ---------------- */

  function syncTargetTab(tabId) {
    var form = addLineForm();
    if (!form) return;
    var inp = form.querySelector('input[name="options_dolitab_fk_tab"]');
    if (!inp) {
      inp = document.createElement("input");
      inp.type = "hidden";
      inp.name = "options_dolitab_fk_tab";
      form.appendChild(inp);
    }
    inp.value = tabId || "";
    [].forEach.call(
      document.querySelectorAll(".dolitab-target-tab"),
      function (i) {
        i.value = tabId || "";
      },
    );
  }

  /* ---------------- onglet Infos ---------------- */

  function toggleHeaderBlock(show) {
    var el = headerBlockEl();
    if (el) el.style.display = show ? "" : "none";
  }

  /* ---------------- actions ---------------- */

  function postAction(fields) {
    var f = document.createElement("form");
    f.method = "POST";
    f.action = window.location.pathname + window.location.search;
    var tok = document.querySelector('input[name="token"]');
    if (tok) fields.token = tok.value;
    Object.keys(fields).forEach(function (k) {
      var i = document.createElement("input");
      i.type = "hidden";
      i.name = k;
      i.value = fields[k];
      f.appendChild(i);
    });
    document.body.appendChild(f);
    f.submit();
  }

  function addTab() {
    var name = window.prompt(
      t("newtabprompt", "Nom du nouvel onglet"),
      t("newtab", "Nouvel onglet"),
    );
    if (name === null) return;
    postAction({ action: "dolitab_addtab", dolitab_label: name });
  }

  function addSubtitle() {
    var name = window.prompt(
      t("newsubtitleprompt", "Nom du sous-titre"),
      t("newsubtitle", "Nouveau sous-titre"),
    );
    if (name === null) return;
    postAction({
      action: "dolitab_addsubtitle",
      dolitab_label: name,
      dolitab_target_tab: currentActiveTab(),
    });
  }

  function addText() {
    postAction({
      action: "dolitab_addtext",
      dolitab_target_tab: currentActiveTab(),
    });
  }

  function renameMarker(lineid) {
    var el = document.querySelector(
      'tr.dolitab-marker[data-lineid="' + lineid + '"] .dolitab-marker-title',
    );
    var name = window.prompt(
      t("renameprompt", "Nouveau nom"),
      el ? el.textContent.trim() : "",
    );
    if (name === null) return;
    postAction({
      action: "dolitab_renamemarker",
      lineid: lineid,
      dolitab_label: name,
    });
  }

  /* Edition en place d'une ligne texte (ne touche que la description). */
  function editText(lineid) {
    var row = document.querySelector(
      'tr.dolitab-marker.dolitab-text[data-lineid="' + lineid + '"]',
    );
    if (!row) return;
    var content = row.querySelector(".dolitab-text-content");
    if (!content || row.querySelector(".dolitab-text-editor")) return;

    var box = document.createElement("div");
    var buttonbox = document.createElement("div");
    box.className = "dolitab-text-editor";
    buttonbox.className = "dolitab-text-editor-buttons";
    var ta = document.createElement("textarea");
    ta.value = (
      content.getAttribute("data-raw") ||
      content.textContent ||
      ""
    ).replace(/<br\s*\/?>/gi, "\n");
    ta.rows = 3;

    var save = document.createElement("button");
    save.type = "button";
    save.className = "button smallpaddingimp";
    save.textContent = t("save", "Enregistrer");
    var cancel = document.createElement("button");
    cancel.type = "button";
    cancel.className = "button button-cancel smallpaddingimp";
    cancel.textContent = t("cancel", "Annuler");

    box.appendChild(ta);
    box.appendChild(document.createElement("br"));
    buttonbox.appendChild(save);
    buttonbox.appendChild(cancel);
    box.appendChild(buttonbox);
    content.style.display = "none";
    content.parentNode.insertBefore(box, content.nextSibling);

    // Editeur riche natif Dolibarr si disponible (CFG.wysiwyg calcule
    // cote serveur dans ActionsDolitab::addHtmlHeader() + script CKEditor
    // deja charge par main.inc.php quand le module fckeditor est actif).
    // Repli sur le textarea brut ci-dessus sinon -- aucune regression.
    // CKEDITOR.replace() exige que l'element soit deja attache au DOM
    // (sinon erreur "editor-incorrect-element", confirmee en Docker) --
    // d'ou l'appel APRES l'insertion de `box` ci-dessus, pas avant.
    var editorInstance = null;
    if (
      CFG.wysiwyg &&
      CFG.wysiwyg.enable &&
      typeof window.CKEDITOR !== "undefined"
    ) {
      ta.id = "dolitab-text-ta-" + lineid;
      editorInstance = window.CKEDITOR.replace(ta.id, {
        customConfig:
          typeof window.ckeditorConfig !== "undefined"
            ? window.ckeditorConfig
            : "",
        toolbar: CFG.wysiwyg.toolbar,
        toolbarStartupExpanded: true,
        height: 150,
      });
    }
    if (!editorInstance) ta.focus();

    cancel.addEventListener("click", function () {
      if (editorInstance) {
        editorInstance.destroy();
        editorInstance = null;
      }
      box.parentNode.removeChild(box);
      content.style.display = "";
    });
    save.addEventListener("click", function () {
      var html = editorInstance
        ? editorInstance.getData()
        : ta.value.replace(/\n/g, "<br>");
      if (editorInstance) {
        editorInstance.destroy();
        editorInstance = null;
      }
      postAction({
        action: "dolitab_edittext",
        lineid: lineid,
        dolitab_html: html,
      });
    });
  }

  /* Reglage d'affichage pur : bascule en memoire + localStorage, sans aller-retour
	   serveur ni impact sur le devis (cf. filoStorageKey). */
  function toggleFilo() {
    CFG.filo = CFG.filo ? 0 : 1;
    safeSet(filoStorageKey(CFG.propalId), CFG.filo ? "1" : "0");
    var btn = document.querySelector(".dolitab-filo");
    if (btn) btn.classList.toggle("on", !!CFG.filo);
    var active = currentActiveTab();
    if (active) applyFilo(active);
  }

  function closeColorPopover() {
    var p = document.querySelector(".dolitab-colorpop");
    if (p) p.parentNode.removeChild(p);
    document.removeEventListener("click", outsideColorClose, true);
  }

  function outsideColorClose(e) {
    if (
      !e.target.closest ||
      !e.target.closest('.dolitab-colorpop, .dolitab-act[data-act="color"]')
    ) {
      closeColorPopover();
    }
  }

  function applyColor(lineid, hex) {
    if (!isValidHexColor(hex)) return;
    postAction({
      action: "dolitab_setcolor",
      lineid: lineid,
      dolitab_color: hex,
    });
  }

  function openColorPopover(lineid, anchor) {
    closeColorPopover();
    var pop = document.createElement("div");
    pop.className = "dolitab-colorpop";

    (CFG.palette || []).forEach(function (hex) {
      if (!isValidHexColor(hex)) return;
      var sw = document.createElement("span");
      sw.className = "dolitab-swatch";
      sw.style.background = hex;
      sw.title = hex;
      sw.addEventListener("click", function () {
        applyColor(lineid, hex);
      });
      pop.appendChild(sw);
    });

    pop.appendChild(document.createElement("br"));
    var label = document.createElement("label");
    label.className = "dolitab-colorpop-custom";
    label.textContent = t("customcolor", "Personnalisé") + " ";
    var input = document.createElement("input");
    input.type = "color";
    var current = anchor.closest("tr.dolitab-marker");
    input.value =
      current && isValidHexColor(current.getAttribute("data-color"))
        ? current.getAttribute("data-color")
        : CFG.defaultColor || "#A9C9E3";
    input.addEventListener("change", function () {
      applyColor(lineid, input.value);
    });
    label.appendChild(input);
    pop.appendChild(label);

    document.body.appendChild(pop);
    var r = anchor.getBoundingClientRect();
    pop.style.left = window.pageXOffset + r.left + "px";
    pop.style.top = window.pageYOffset + r.bottom + 4 + "px";

    setTimeout(function () {
      document.addEventListener("click", outsideColorClose, true);
    }, 0);
  }

  function handleAct(act, lineid, anchor) {
    switch (act) {
      case "rename":
        return renameMarker(lineid);
      case "edittext":
        return editText(lineid);
      case "color":
        return openColorPopover(lineid, anchor);
      case "left":
        return postAction({
          action: "dolitab_movetab",
          lineid: lineid,
          direction: -1,
        });
      case "right":
        return postAction({
          action: "dolitab_movetab",
          lineid: lineid,
          direction: 1,
        });
      case "delete":
        return postAction({ action: "dolitab_ask_delete", lineid: lineid });
      case "delmarker":
        return postAction({ action: "dolitab_delmarker", lineid: lineid });
      case "pagebreak": {
        var on = anchor.classList.contains("on");
        return postAction({
          action: "dolitab_setpagebreak",
          lineid: lineid,
          value: on ? 0 : 1,
        });
      }
      case "subtotal": {
        var onSub = anchor.classList.contains("on");
        return postAction({
          action: "dolitab_setsubtotal",
          lineid: lineid,
          value: onSub ? 0 : 1,
        });
      }
      case "lineexclude": {
        var onIncl = anchor.classList.contains("on");
        return postAction({
          action: "dolitab_setlineexclude",
          lineid: lineid,
          value: onIncl ? 1 : 0,
        });
      }
    }
  }

  function wireActions() {
    var bar = document.querySelector(".dolitab-tabbar");
    if (bar) {
      bar.addEventListener("click", function (e) {
        var act = e.target.closest && e.target.closest(".dolitab-act");
        if (act) {
          e.preventDefault();
          e.stopPropagation();
          return handleAct(
            act.getAttribute("data-act"),
            act.getAttribute("data-lineid"),
            act,
          );
        }
        var p = e.target.closest && e.target.closest(".dolitab-pill");
        if (p) {
          e.preventDefault();
          var v = p.getAttribute("data-tab");
          if (v === "addtab") return addTab();
          if (v === "addsub") return addSubtitle();
          if (v === "addtext") return addText();
          return selectTab(v === INFOS ? INFOS : parseInt(v, 10));
        }
        if (e.target.closest && e.target.closest(".dolitab-filo")) {
          e.preventDefault();
          return toggleFilo();
        }
      });
    }

    // Bandes de sous-titres dans le tableau : rename / delete restent en ligne.
    if (STATE.table) {
      STATE.table.addEventListener("click", function (e) {
        var a = e.target.closest && e.target.closest(".dolitab-act");
        if (a) {
          e.preventDefault();
          return handleAct(
            a.getAttribute("data-act"),
            a.getAttribute("data-lineid"),
            a,
          );
        }
        // Poignee de glisser-depose (v3) : jamais un clic de repli.
        if (e.target.closest && e.target.closest(".linecolmove")) return;
        var subtitleRow =
          e.target.closest && e.target.closest("tr.dolitab-subtitle");
        if (subtitleRow) {
          return toggleCollapse(rowLineId(subtitleRow));
        }
      });
    }
  }

  /* ---------------- init ---------------- */

  function init() {
    if (document.querySelector(".dolitab-tabbar")) return;

    var table = findLinesTable();
    if (!table) return; // pas de tableau de lignes -> on ne fait rien

    moveAddLineRowsToTop(table);

    STATE.table = table;
    STATE.rows = tableRows(table);
    STATE.canon = STATE.rows.slice();
    fixDraggableMarkerColspans(STATE.rows, countTableColumns(table));
    STATE.subtitleOf = computeSubtitleOwnership(STATE.rows);
    STATE.collapsedSubtitles = {};
    STATE.rows.forEach(function (tr) {
      if (
        rowKind(tr) === "subtitle" &&
        tr.getAttribute("data-collapsed") === "1"
      ) {
        STATE.collapsedSubtitles[rowLineId(tr)] = true;
      }
    });

    STATE.rows.forEach(function (tr) {
      if (rowKind(tr) !== "line") return;
      var lid = rowLineId(tr);
      if (!lid) return;
      var member = CFG.subtotalMembers[lid] || CFG.subtotalMembers[String(lid)];
      if (member) decorateSubtotalMember(tr, lid, member);
    });

    // CFG.filo arrive du serveur avec le defaut site-wide ; un choix deja fait par
    // le redacteur sur ce devis (dans ce navigateur) prend le pas.
    var storedFilo = safeGet(filoStorageKey(CFG.propalId));
    if (storedFilo !== null) CFG.filo = storedFilo === "1" ? 1 : 0;

    var bar = buildTabBar();
    table.parentNode.insertBefore(bar, table);

    wireActions();

    if (!CFG.tabs.length) {
      // aucun onglet : barre reduite a "+ Onglet", aucun masquage.
      return;
    }

    document.body.classList.add("dolitab-active");
    var stored = safeGet(activeTabStorageKey(CFG.propalId));
    var ids = CFG.tabs.map(function (x) {
      return String(x.lineid);
    });
    var initial =
      stored && ids.indexOf(stored) !== -1
        ? parseInt(stored, 10)
        : CFG.tabs[0].lineid;
    selectTab(initial);

    /* Ligne fraichement creee par la requete precedente (dolitab_addsubtitle /
		   dolitab_addtext) : le tab actif est deja restaure ci-dessus, donc la ligne
		   n'est jamais masquee par le filtre d'onglet a ce stade. */
    if (CFG.justCreated && CFG.justCreated.lineid) {
      var newRow = document.querySelector(
        'tr.dolitab-marker[data-lineid="' + CFG.justCreated.lineid + '"]',
      );
      if (newRow) {
        if (typeof newRow.scrollIntoView === "function") {
          newRow.scrollIntoView({ block: "center" });
        }
        if (CFG.justCreated.type === "text") {
          editText(CFG.justCreated.lineid);
        } else if (CFG.justCreated.type === "subtitle") {
          // On ne connait pas l'evenement exact sur lequel Dolibarr
          // initialise Select2 sur #idprod (ni DOMContentLoaded ni
          // window.load ne suffisent, confirme par deux essais
          // infructueux -- "called on an element that is not using
          // Select2" en le declenchant trop tot). On attend donc la
          // CONDITION elle-meme (classe posee par Select2 une fois
          // initialise) par sondage, avec une limite pour ne jamais
          // boucler indefiniment si l'init n'arrive pas.
          var dolitabSelect2Attempts = 0;
          var dolitabSelect2Poll = window.setInterval(function () {
            dolitabSelect2Attempts++;
            var ready =
              window.jQuery &&
              jQuery("#idprod").length &&
              jQuery("#idprod").hasClass("select2-hidden-accessible");
            if (ready) {
              window.clearInterval(dolitabSelect2Poll);
              jQuery("#idprod").select2("open");
            } else if (dolitabSelect2Attempts >= 30) {
              // ~3s a 100ms/tick, on abandonne
              window.clearInterval(dolitabSelect2Poll);
            }
          }, 100);
        }
      }
    }
  }

  if (typeof window !== "undefined") {
    window.Dolitab = {
      activeTabStorageKey: activeTabStorageKey,
      filoStorageKey: filoStorageKey,
      readableTextColor: readableTextColor,
      isValidHexColor: isValidHexColor,
      rowKind: rowKind,
      rowLineId: rowLineId,
      tabOf: tabOf,
      markerLabel: markerLabel,
      reverseWithin: reverseWithin,
      _init: init,
      _selectTab: selectTab,
    };
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", init);
    } else {
      init();
    }
  }
})();
