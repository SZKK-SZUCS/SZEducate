import { render, useState, useEffect, useRef } from "@wordpress/element";
import {
  TextControl,
  TextareaControl,
  SelectControl,
  RadioControl,
  CheckboxControl,
  ToggleControl,
  Button,
  Spinner,
  Notice,
  TabPanel,
  FormTokenField,
} from "@wordpress/components";
import apiFetch from "@wordpress/api-fetch";
import { filterAllowedOptions, onlyAllowedValue } from "./allowed-options";

const FIXED_FORMATS = [
  "BSc",
  "MSc",
  "Osztatlan",
  "Felsőoktatási szakképzés",
  "Szakirányú továbbképzés",
  "Mikroképzés",
  "Előkészítő",
];

const parseOptions = (optionsString) => {
  if (!optionsString) return [{ label: "Válassz...", value: "" }];
  const opts = optionsString
    .split(";")
    .map((opt) => opt.trim())
    .filter((opt) => opt !== "")
    .map((opt) => ({ label: opt, value: opt }));
  return [{ label: "Válassz...", value: "" }, ...opts];
};

// A boolean mezők értéke stringként is érkezhet (pl. Excel importból: "0"/"1"),
// ahol a sima "!!value" JS-ben félrevezető, mert a "0" string igaz értékű -
// ellentétben a backend (PHP) logikájával, ami falsy-nak veszi. Ez a helper
// a backend oldali "1"/"true"/"igaz"/stb. és "0"/"false"/"hamis"/stb. jelentését
// tükrözi, hogy a kapcsoló mindig ugyanazt mutassa, amit elmentettünk.
const toBoolValue = (val) => {
  if (typeof val === "string") {
    const normalized = val.trim().toLowerCase();
    return !["", "0", "false", "hamis", "nem", "no", "n"].includes(normalized);
  }
  return !!val;
};

// A "Munkarend csoportok" beágyazott lista Variánsok sorainál a szerkesztőben is
// egyértelművé kell tenni, hogy Állami finanszírozású sornál nem kell (és a widget
// figyelmen kívül is hagyja) az ár típusa/összeg - ezekhez a konvenció-szerű
// al-mező kulcsokhoz nem beviteli mezőt, hanem magyarázó szöveget mutatunk.
// (A séma az "ar-tipusa" kötőjeles kulcsot használja; a régi "ar_tipus" is bent
// marad, hogy egy korábbi szerkezetű adat se essen ki a kezelésből.)
const PRICE_LIKE_SUBFIELD_KEYS = ["ar-tipusa", "ar_tipus", "osszeg"];
const isStateFundedRow = (row) =>
  Object.values(row || {}).some(
    (v) => typeof v === "string" && v.toLowerCase().includes("állami"),
  );

// Egy csoport (fül) láthatósága a "kepzesi_forma" pivot-mezőtől vagy egy explicit
// feltételtől függhet - ugyanezt a logikát használja a fül-építés ÉS a validáció is,
// hogy a kettő soha ne tudjon egymástól eltérni.
const isGroupVisible = (group, formData) => {
  if (group.group_id === "alap_adatok") return true;
  if (FIXED_FORMATS.includes(group.group_label)) {
    return group.group_label === (formData["kepzesi_forma"] || "");
  }
  if (group.condition && group.condition.operator) {
    const c = group.condition;
    const targetVal = formData[c.field];
    const stringVal = Array.isArray(targetVal)
      ? targetVal.join(",")
      : String(targetVal || "");
    switch (c.operator) {
      case "==":
        return stringVal === c.value;
      case "!=":
        return stringVal !== c.value;
      case "not_empty":
        return stringVal.trim() !== "";
      case "empty":
        return stringVal.trim() === "";
      case "contains":
        return stringVal.includes(c.value);
      default:
        return true;
    }
  }
  return true;
};

// Ezek a mezőtípusok jellemzően rövidek (egy input/dropdown/kapcsoló szélességűek),
// ezért egy sorba kerülhetnek egymás mellé - a többi (textarea, wysiwyg, lista-jellegű
// mezők) mindig saját, teljes szélességű sort kap. A tényleges elrendezés (hány fér el
// egymás mellett) a flexbox tördelésre van bízva, a konténer aktuális szélessége szerint.
const COMPACT_FIELD_TYPES = [
  "text",
  "number",
  "date",
  "email",
  "url",
  "select",
  "radio",
  "boolean",
  "true_false",
];
const isCompactFieldType = (type) => COMPACT_FIELD_TYPES.includes(type);

const isFieldEmpty = (field, val) => {
  if (field.type === "boolean" || field.type === "true_false") return false;
  if (val === undefined || val === null) return true;
  if (field.type === "repeater" || field.type === "links") {
    return !Array.isArray(val) || val.length === 0;
  }
  if (Array.isArray(val)) return val.length === 0;
  if (typeof val === "string") return val.trim() === "";
  return false;
};

// Egy csoport kötelező mezőinek kitöltöttsége - a fül-fejlécben megjelenő jelvényhez.
// Csak a ténylegesen szerkeszthető (nem readonly) kötelező mezőket számoljuk.
const getGroupCompletion = (group) => {
  if (!group.fields) return null;
  const required = group.fields.filter((f) => f.is_required && !f.is_readonly);
  if (required.length === 0) return null;
  return required;
};

const HelpTextUi = ({ text }) => {
  if (!text) return null;
  return (
    <p
      style={{
        fontSize: "12px",
        color: "#646970",
        marginTop: "4px",
        marginBottom: "10px",
        fontStyle: "italic",
        lineHeight: "1.4",
      }}>
      {text}
    </p>
  );
};

const EmptyStateRow = ({ children }) => (
  <div
    style={{
      padding: "14px",
      textAlign: "center",
      color: "#8c8f94",
      fontSize: "13px",
      background: "#fbfbfc",
      border: "1px dashed #dcdcde",
      borderRadius: "4px",
    }}>
    {children}
  </div>
);

// Azok a jelölőnégyzet-mezők, ahol a séma-opciók mellett szabad szöveges érték is
// felvehető (pl. "2027 február"). Szándékosan kulcs szerint, nem minden checkbox
// mezőre: a többi (pl. képzési terület) értékkészlete zárt kell maradjon.
const CUSTOM_VALUE_CHECKBOX_KEYS = ["indulas_idoszaka"];

// Régi hibás adatok javítása: egyes képzéseknél a többszavas opció szavanként szétesve
// tárolódik ("Szeptemberi; általános; eljárás" a "Szeptemberi általános eljárás" helyett),
// és emiatt egyik opció sem látszott bejelölve. Ha az egymás utáni elemek pontosan egy
// többszavas séma-opció szavai, visszaállítjuk az opciót. Ami nem illeszkedik, érintetlen.
const reassembleSplitOptions = (values, optionsString) => {
  const known = (optionsString || "")
    .split(";")
    .map((o) => o.trim())
    .filter((o) => o !== "");
  const multiWord = known
    .filter((o) => /\s/.test(o))
    .map((o) => ({ opt: o, words: o.split(/\s+/) }))
    .sort((a, b) => b.words.length - a.words.length);
  if (multiWord.length === 0) return values;

  // A vesszővel összefűzött maradékok ("eljárás, Februári") külön elemek, de csak ha
  // az elem nem maga is ismert opció (az opcióban legitim vessző lehet).
  const out = [];
  values.forEach((v) => {
    const s = String(v).trim();
    if (s.includes(",") && !known.includes(s)) {
      s.split(",")
        .map((p) => p.trim())
        .filter(Boolean)
        .forEach((p) => out.push(p));
    } else if (s !== "") {
      out.push(s);
    }
  });

  multiWord.forEach(({ opt, words }) => {
    for (let i = 0; i + words.length <= out.length; i++) {
      if (words.every((w, j) => out[i + j] === w)) {
        out.splice(i, words.length, opt);
      }
    }
  });
  return out.filter((v, i) => out.indexOf(v) === i);
};

// Az egyedi érték a többi opcióval együtt egy ";"-vel elválasztott listában tárolódik,
// ezért a ";" nem maradhat benne - különben az érték két külön elemre esne szét.
const normalizeCustomValue = (text) =>
  String(text || "")
    .replace(/;/g, " ")
    .replace(/\s+/g, " ")
    .trim();

const CustomValueInput = ({ selectedValues, knownOptions, onAdd }) => {
  const [text, setText] = useState("");
  const [notice, setNotice] = useState("");

  const add = () => {
    const clean = normalizeCustomValue(text);
    if (clean === "") return;
    const exists = [...knownOptions, ...selectedValues].some(
      (v) => v.toLowerCase() === clean.toLowerCase(),
    );
    if (exists) {
      setNotice("Ez az időszak már szerepel a listában.");
      return;
    }
    setNotice("");
    onAdd(clean);
    setText("");
  };

  return (
    <div style={{ marginTop: "4px" }}>
      <div style={{ display: "flex", gap: "8px", alignItems: "flex-end" }}>
        <div style={{ flex: 1 }}>
          <TextControl
            label="Egyéb időszak (szabad szöveg)"
            placeholder="pl. 2027 február"
            value={text}
            onChange={(v) => {
              setText(v);
              setNotice("");
            }}
            onKeyDown={(e) => {
              // Enter ne küldje be az egész képzés-űrlapot, csak vegye fel az értéket.
              if (e.key === "Enter") {
                e.preventDefault();
                add();
              }
            }}
            __nextHasNoMarginBottom
          />
        </div>
        <Button variant="secondary" onClick={add} disabled={!text.trim()}>
          Hozzáadás
        </Button>
      </div>
      {notice && (
        <p style={{ fontSize: "12px", color: "#b32d2e", margin: "4px 0 0" }}>
          {notice}
        </p>
      )}
    </div>
  );
};

const KeywordControl = ({
  label,
  fieldKey,
  value,
  isReadonly,
  helpText,
  onChange,
}) => {
  const [suggestions, setSuggestions] = useState([]);

  useEffect(() => {
    apiFetch({ path: `/szeducate/v1/client/field-options?key=${fieldKey}` })
      .then((res) => {
        setSuggestions(res);
      })
      .catch(() => {});
  }, [fieldKey]);

  const tokens =
    typeof value === "string" && value !== ""
      ? value
          .split(";")
          .map((v) => v.trim())
          .filter(Boolean)
      : Array.isArray(value)
      ? value
      : [];

  return (
    <div
      style={{
        opacity: isReadonly ? 0.7 : 1,
        pointerEvents: isReadonly ? "none" : "auto",
      }}>
      <div style={{ marginBottom: "4px" }}>{label}</div>
      <HelpTextUi text={helpText} />
      <FormTokenField
        value={tokens}
        suggestions={suggestions}
        onChange={(newTokens) => {
          onChange(fieldKey, newTokens.join("; "));
        }}
        disabled={isReadonly}
      />
    </div>
  );
};

// A WordPress mag NEM tartalmazza a hivatalos TinyMCE "table" pluginjét (a
// wp-includes/js/tinymce/plugins/ alatt egyetlen WP-telepítésen sincs ilyen mappa) - ha
// ezt kérnénk a plugins listában, a TinyMCE megpróbálná letölteni egy nem létező
// fájlból, ami mindig 404-et ad és minden táblázat-gomb néma marad. Ehelyett egy teljes,
// saját táblázatszerkesztő pluginot regisztrálunk közvetlenül JS-ből (nincs külön fájl,
// nem lehet 404-elni): sor/oszlop beszúrás-törlés-másolás, cellaegyesítés/-felosztás,
// fejléc sor, valamint cella- és táblázat-tulajdonságok egy legördülő menüből.
// (Jobbklikk-menüt szándékosan NEM adunk hozzá: azt TinyMCE 4-ben a "contextmenu" plugin
// biztosítaná, ami szintén nincs a WP-be csomagolva - inkább nem építünk rá funkciót,
// mint hogy megint egy csendben nem működő gombunk legyen.)
const registerSzeducateTablePlugin = () => {
  if (!window.tinymce || !window.tinymce.PluginManager) return;
  if (window.tinymce.PluginManager.get("szeducate_table")) return;

  window.tinymce.PluginManager.add("szeducate_table", function (editor) {
    // Az "editor.dom" csak a szerkesztő teljes inicializálása UTÁN érvényes - ha itt,
    // a plugin regisztrálásakor (túl korán) mentenénk el egyszer egy sima változóba, a
    // hivatkozás örökre "undefined" maradna (pontosan ez okozta az előző hibát: a
    // táblázat-beszúrás popup OK gombja "Cannot read properties of undefined (reading
    // 'create')" hibával elszállt). Ehelyett minden metódushíváskor frissen kérjük le a
    // valódi editor.dom-ot, és hozzá kötjük a "this"-t (a DOMUtils metódusai belül saját
    // magukra hivatkoznak).
    const dom = new Proxy(
      {},
      {
        get(_target, prop) {
          const value = editor.dom[prop];
          return typeof value === "function" ? value.bind(editor.dom) : value;
        },
      },
    );

    const getCell = () => dom.getParent(editor.selection.getNode(), "td,th");
    const getRow = (cell) => (cell ? dom.getParent(cell, "tr") : null);
    const getTable = (cell) => (cell ? dom.getParent(cell, "table") : null);
    const rowIndexInTable = (table, row) =>
      dom.select("tr", table).indexOf(row);

    // --- Húzással kijelölhető cellatartomány -------------------------------------
    // A hivatalos TinyMCE "table" plugin nélkül a böngésző alapból csak SZÖVEGET jelöl
    // ki, akkor is, ha a húzás cellahatárokon átnyúlik - nincs "ez a 6 cella van
    // kijelölve" fogalma. Ezt saját egér-figyeléssel pótoljuk: lenyomás egy cellában,
    // húzás egy másikig kirajzolja a köztük lévő téglalapot, ezt használja aztán az
    // egyesítés és a cella-tulajdonságok (háttérszín stb.) parancs is.
    const SELECTED_CLASS = "szeducate-cell-selected";
    let selectionAnchor = null;
    let selectedCells = [];
    let isDragSelecting = false;

    const clearSelectionHighlight = () => {
      selectedCells.forEach((c) => dom.removeClass(c, SELECTED_CLASS));
      selectedCells = [];
    };

    const computeCellRectangle = (table, cellA, cellB) => {
      const rows = dom.select("tr", table);
      const rowA = rowIndexInTable(table, getRow(cellA));
      const rowB = rowIndexInTable(table, getRow(cellB));
      const colA = cellColumnIndex(cellA);
      const colB = cellColumnIndex(cellB);
      if (rowA === -1 || rowB === -1) return [];

      const minRow = Math.min(rowA, rowB);
      const maxRow = Math.max(rowA, rowB);
      const minCol = Math.min(colA, colB);
      const maxCol = Math.max(colA, colB);

      const cells = [];
      for (let r = minRow; r <= maxRow; r++) {
        const row = rows[r];
        if (!row) continue;
        for (let c = minCol; c <= maxCol; c++) {
          const cell = cellAtColumnIndex(row, c);
          if (cell && cells.indexOf(cell) === -1) cells.push(cell);
        }
      }
      return cells;
    };

    editor.on("mousedown", function (e) {
      const cell = dom.getParent(e.target, "td,th");
      clearSelectionHighlight();
      if (!cell) {
        selectionAnchor = null;
        return;
      }
      selectionAnchor = cell;
      isDragSelecting = true;
    });

    editor.on("mouseover", function (e) {
      if (!isDragSelecting || !selectionAnchor) return;
      const cell = dom.getParent(e.target, "td,th");
      if (!cell) return;
      const table = getTable(cell);
      if (!table || getTable(selectionAnchor) !== table) return;

      if (cell !== selectionAnchor) {
        // Amint a húzás átlép egy másik cellába, eltüntetjük a böngésző saját
        // szöveg-kijelölését, hogy ne zavarjon be a saját cella-kijelölésünk mellett.
        try {
          editor.selection.collapse(true);
        } catch (err) {
          /* nem kritikus, csak vizuális */
        }
      }

      clearSelectionHighlight();
      const rect = computeCellRectangle(table, selectionAnchor, cell);
      rect.forEach((c) => dom.addClass(c, SELECTED_CLASS));
      selectedCells = rect;
    });

    editor.on("mouseup", function () {
      isDragSelecting = false;
    });

    // Minden szerkesztő-parancsot a TinyMCE undo/redo és esemény-rendszerébe ágyazunk
    // (undoManager.transact + explicit "change" esemény). Enélkül a közvetlen DOM-
    // módosítás ugyan LÁTSZIK az editorban, de sem a Ctrl+Z nem tudja visszavonni, sem a
    // mentés-figyelőnk ("Change KeyUp") nem veszi észre, hogy változott valami - vagyis a
    // sor/oszlop másolása, törlése, egyesítése stb. NÉZETRE megtörténik, de MENTÉSKOR
    // elveszik. Ez volt az előző verzió fő hibája.
    const runEdit = (fn) => {
      editor.undoManager.transact(fn);
      editor.fire("change");
    };

    // A cella "vizuális" oszlopindexe a sorban - a colspan-eket is figyelembe véve,
    // hogy oszlop beszúrás/törlés/másolás akkor is a megfelelő helyre találjon, ha a
    // táblázatban már vannak egyesített cellák.
    const cellColumnIndex = (cell) => {
      const row = getRow(cell);
      if (!row) return -1;
      let idx = 0;
      for (let i = 0; i < row.children.length; i++) {
        if (row.children[i] === cell) return idx;
        idx += parseInt(row.children[i].getAttribute("colspan") || "1", 10);
      }
      return idx;
    };

    const cellAtColumnIndex = (row, colIndex) => {
      if (!row) return null;
      let idx = 0;
      for (let i = 0; i < row.children.length; i++) {
        const span = parseInt(
          row.children[i].getAttribute("colspan") || "1",
          10,
        );
        if (colIndex >= idx && colIndex < idx + span) return row.children[i];
        idx += span;
      }
      return null;
    };

    const buildCell = (isHeader) => {
      const cell = dom.create(isHeader ? "th" : "td", {
        style: "border:1px solid #ccc;padding:6px;",
      });
      cell.innerHTML = "&nbsp;";
      return cell;
    };

    const appendMerged = (target, source) => {
      const targetHtml = target.innerHTML === "&nbsp;" ? "" : target.innerHTML;
      const sourceHtml = source.innerHTML === "&nbsp;" ? "" : source.innerHTML;
      const combined = [targetHtml, sourceHtml].filter(Boolean).join(" ");
      target.innerHTML = combined || "&nbsp;";
    };

    const insertTableDialog = () => {
      editor.windowManager.open({
        title: "Táblázat beszúrása",
        body: [
          { type: "textbox", name: "rows", label: "Sorok száma", value: "2" },
          {
            type: "textbox",
            name: "cols",
            label: "Oszlopok száma",
            value: "2",
          },
          {
            type: "checkbox",
            name: "header",
            label: "Fejléc sor hozzáadása",
            checked: true,
          },
          {
            type: "textbox",
            name: "border",
            label: "Szegély vastagsága (px)",
            value: "1",
          },
        ],
        onsubmit: function (e) {
          const rows = parseInt(e.data.rows, 10);
          const cols = parseInt(e.data.cols, 10);
          if (!rows || !cols || rows < 1 || cols < 1) return;

          runEdit(() => {
            const border = parseInt(e.data.border, 10) || 0;
            const table = dom.create("table", {
              style: "border-collapse:collapse;width:100%;",
              border: String(border),
            });
            const tbody = dom.create("tbody");

            for (let r = 0; r < rows; r++) {
              const tr = dom.create("tr");
              for (let c = 0; c < cols; c++) {
                tr.appendChild(buildCell(!!e.data.header && r === 0));
              }
              tbody.appendChild(tr);
            }
            table.appendChild(tbody);

            editor.insertContent(table.outerHTML + "<p>&nbsp;</p>");
          });
        },
      });
    };

    // Minden lenti parancs egy KONKRÉT cellán dolgozik, amit a hívó ad át (nem a
    // kattintás pillanatában lekérdezett élő kijelöléssel) - lásd az "activeCell"
    // mentését a menü megnyitásakor, lentebb.
    const insertRow = (cell, before) => {
      const row = getRow(cell);
      if (!row) return;
      runEdit(() => {
        const newRow = dom.create("tr");
        for (let i = 0; i < row.children.length; i++) {
          newRow.appendChild(buildCell(row.children[i].tagName === "TH"));
        }
        row.parentNode.insertBefore(newRow, before ? row : row.nextSibling);
      });
    };

    const deleteRow = (cell) => {
      const row = getRow(cell);
      const table = getTable(cell);
      if (!row || !table) return;

      if (dom.select("tr", table).length <= 1) {
        if (window.confirm("Ez az utolsó sor - törlöd az egész táblázatot?")) {
          runEdit(() => dom.remove(table));
        }
        return;
      }
      runEdit(() => dom.remove(row));
    };

    const duplicateRow = (cell) => {
      const row = getRow(cell);
      if (!row) return;
      runEdit(() =>
        row.parentNode.insertBefore(row.cloneNode(true), row.nextSibling),
      );
    };

    const insertColumn = (cell, before) => {
      const table = getTable(cell);
      if (!cell || !table) return;
      const colIndex = cellColumnIndex(cell);

      runEdit(() => {
        dom.select("tr", table).forEach((row) => {
          const target = cellAtColumnIndex(row, colIndex);
          if (!target) return;
          const newCell = buildCell(target.tagName === "TH");
          target.parentNode.insertBefore(
            newCell,
            before ? target : target.nextSibling,
          );
        });
      });
    };

    const deleteColumn = (cell) => {
      const table = getTable(cell);
      if (!cell || !table) return;

      const rows = dom.select("tr", table);
      if (rows.length && rows[0].children.length <= 1) {
        if (
          window.confirm("Ez az utolsó oszlop - törlöd az egész táblázatot?")
        ) {
          runEdit(() => dom.remove(table));
        }
        return;
      }

      const colIndex = cellColumnIndex(cell);
      runEdit(() => {
        rows.forEach((row) => {
          const target = cellAtColumnIndex(row, colIndex);
          if (target) dom.remove(target);
        });
      });
    };

    const duplicateColumn = (cell) => {
      const table = getTable(cell);
      if (!cell || !table) return;
      const colIndex = cellColumnIndex(cell);

      runEdit(() => {
        dom.select("tr", table).forEach((row) => {
          const target = cellAtColumnIndex(row, colIndex);
          if (!target) return;
          target.parentNode.insertBefore(
            target.cloneNode(true),
            target.nextSibling,
          );
        });
      });
    };

    const mergeRight = (cell) => {
      const next = cell && cell.nextElementSibling;
      if (!cell || !next) return;

      runEdit(() => {
        const curSpan = parseInt(cell.getAttribute("colspan") || "1", 10);
        const nextSpan = parseInt(next.getAttribute("colspan") || "1", 10);
        cell.setAttribute("colspan", String(curSpan + nextSpan));
        appendMerged(cell, next);
        dom.remove(next);
      });
    };

    const mergeDown = (cell) => {
      const row = getRow(cell);
      if (!cell || !row || !row.nextElementSibling) return;
      const below = cellAtColumnIndex(
        row.nextElementSibling,
        cellColumnIndex(cell),
      );
      if (!below) return;

      runEdit(() => {
        const curSpan = parseInt(cell.getAttribute("rowspan") || "1", 10);
        const belowSpan = parseInt(below.getAttribute("rowspan") || "1", 10);
        cell.setAttribute("rowspan", String(curSpan + belowSpan));
        appendMerged(cell, below);
        dom.remove(below);
      });
    };

    const splitCell = (cell) => {
      const row = getRow(cell);
      if (!cell || !row) return;

      const colspan = parseInt(cell.getAttribute("colspan") || "1", 10);
      const rowspan = parseInt(cell.getAttribute("rowspan") || "1", 10);
      if (colspan <= 1 && rowspan <= 1) return;

      runEdit(() => {
        const colIndex = cellColumnIndex(cell);
        const isHeader = cell.tagName === "TH";

        if (colspan > 1) {
          for (let i = 1; i < colspan; i++) {
            cell.parentNode.insertBefore(buildCell(isHeader), cell.nextSibling);
          }
          cell.removeAttribute("colspan");
        }

        if (rowspan > 1) {
          let curRow = row;
          for (let i = 1; i < rowspan; i++) {
            curRow = curRow.nextElementSibling;
            if (!curRow) break;
            const before = cellAtColumnIndex(curRow, colIndex + 1);
            const newCell = buildCell(isHeader);
            if (before) curRow.insertBefore(newCell, before);
            else curRow.appendChild(newCell);
          }
          cell.removeAttribute("rowspan");
        }
      });
    };

    // A húzással kijelölt (téglalap alakú) cellatartomány egyesítése egyetlen cellává -
    // ez a "több cella egyszerre" egyesítés, a mergeRight/mergeDown pedig a gyors,
    // egy-szomszédos verzió marad külön parancsként.
    const mergeSelectedCells = () => {
      if (selectedCells.length < 2) {
        window.alert(
          "Előbb jelölj ki (kattintás + húzás) legalább két cellát!",
        );
        return;
      }
      const table = getTable(selectedCells[0]);
      if (!table) return;

      runEdit(() => {
        const withPos = selectedCells.map((c) => ({
          cell: c,
          row: rowIndexInTable(table, getRow(c)),
          col: cellColumnIndex(c),
        }));
        const minRow = Math.min(...withPos.map((p) => p.row));
        const maxRow = Math.max(...withPos.map((p) => p.row));
        const minCol = Math.min(...withPos.map((p) => p.col));
        const maxCol = Math.max(...withPos.map((p) => p.col));
        const host = withPos.find((p) => p.row === minRow && p.col === minCol);
        if (!host) return;

        const pieces = [];
        withPos.forEach((p) => {
          const html = p.cell.innerHTML === "&nbsp;" ? "" : p.cell.innerHTML;
          if (html) pieces.push(html);
          if (p.cell !== host.cell) dom.remove(p.cell);
        });

        host.cell.setAttribute("colspan", String(maxCol - minCol + 1));
        host.cell.setAttribute("rowspan", String(maxRow - minRow + 1));
        host.cell.innerHTML = pieces.join(" ") || "&nbsp;";
        dom.removeClass(host.cell, SELECTED_CLASS);
      });

      selectedCells = [];
    };

    const toggleHeaderRow = (cell) => {
      const table = getTable(cell);
      const firstRow = table && dom.select("tr", table)[0];
      if (!firstRow || !firstRow.children.length) return;

      runEdit(() => {
        const makeHeader = firstRow.children[0].tagName !== "TH";
        Array.prototype.slice.call(firstRow.children).forEach((td) => {
          dom.rename(td, makeHeader ? "th" : "td");
        });
      });
    };

    const deleteTable = (cell) => {
      const table = getTable(cell);
      if (!table) return;
      if (window.confirm("Biztosan törlöd a teljes táblázatot?")) {
        runEdit(() => dom.remove(table));
      }
    };

    const tablePropertiesDialog = (cell) => {
      const table = getTable(cell);
      if (!table) return;

      let align = "";
      if (
        dom.getStyle(table, "margin-left") === "auto" &&
        dom.getStyle(table, "margin-right") === "auto"
      ) {
        align = "center";
      } else if (dom.getStyle(table, "margin-right") === "auto") {
        align = "left";
      } else if (dom.getStyle(table, "margin-left") === "auto") {
        align = "right";
      }

      editor.windowManager.open({
        title: "Táblázat tulajdonságai",
        body: [
          {
            type: "textbox",
            name: "width",
            label: "Szélesség (pl. 100% vagy 600px)",
            value: dom.getStyle(table, "width") || "100%",
          },
          {
            type: "textbox",
            name: "border",
            label: "Szegély vastagsága (px)",
            value: table.getAttribute("border") || "1",
          },
          {
            type: "listbox",
            name: "align",
            label: "Igazítás",
            values: [
              { text: "Alapértelmezett", value: "" },
              { text: "Balra", value: "left" },
              { text: "Középre", value: "center" },
              { text: "Jobbra", value: "right" },
            ],
            value: align,
          },
        ],
        onsubmit: function (e) {
          runEdit(() => {
            dom.setStyle(table, "width", e.data.width);
            table.setAttribute("border", e.data.border);

            const margins = {
              left: ["0", "auto"],
              center: ["auto", "auto"],
              right: ["auto", "0"],
              "": ["", ""],
            }[e.data.align] || ["", ""];
            dom.setStyle(table, "margin-left", margins[0]);
            dom.setStyle(table, "margin-right", margins[1]);
          });
        },
      });
    };

    // "cells" egy vagy több cella - ha húzással több van kijelölve, mindegyikre
    // ugyanazt az egy döntést alkalmazzuk (mint pl. Excelben a kijelölt tartomány
    // formázásakor).
    const cellPropertiesDialog = (cells) => {
      if (!cells || !cells.length) return;
      const first = cells[0];

      editor.windowManager.open({
        title:
          cells.length > 1
            ? `Cella tulajdonságai (${cells.length} kijelölt cella)`
            : "Cella tulajdonságai",
        body: [
          {
            type: "colorpicker",
            name: "bgcolor",
            label: "Háttérszín",
            value: dom.getStyle(first, "background-color") || "",
          },
          {
            type: "listbox",
            name: "align",
            label: "Vízszintes igazítás",
            values: [
              { text: "Alapértelmezett", value: "" },
              { text: "Balra", value: "left" },
              { text: "Középre", value: "center" },
              { text: "Jobbra", value: "right" },
            ],
            value: dom.getStyle(first, "text-align") || "",
          },
          {
            type: "listbox",
            name: "valign",
            label: "Függőleges igazítás",
            values: [
              { text: "Alapértelmezett", value: "" },
              { text: "Fent", value: "top" },
              { text: "Középen", value: "middle" },
              { text: "Lent", value: "bottom" },
            ],
            value: dom.getStyle(first, "vertical-align") || "",
          },
        ],
        onsubmit: function (e) {
          runEdit(() => {
            cells.forEach((cell) => {
              if (e.data.bgcolor)
                dom.setStyle(cell, "background-color", e.data.bgcolor);
              dom.setStyle(cell, "text-align", e.data.align || "");
              dom.setStyle(cell, "vertical-align", e.data.valign || "");
            });
          });
        },
      });
    };

    // A "colgroup/col" a megbízható módja az oszlopszélesség beállításának (a puszta
    // cella-szélesség stílust a böngészők gyakran felülbírálják a tartalom vagy a többi
    // sor alapján) - ha még nincs colgroup, létrehozunk egyet a jelenlegi oszlopszámmal.
    const ensureColgroup = (table) => {
      let colgroup = dom.select("colgroup", table)[0];
      const firstRow = dom.select("tr", table)[0];
      const colCount = firstRow ? firstRow.children.length : 0;

      if (!colgroup) {
        colgroup = dom.create("colgroup");
        table.insertBefore(colgroup, table.firstChild);
      }

      const existingCols = dom.select("col", colgroup);
      for (let i = existingCols.length; i < colCount; i++) {
        colgroup.appendChild(dom.create("col"));
      }
      return colgroup;
    };

    const columnWidthDialog = (cell) => {
      const table = getTable(cell);
      if (!table) return;
      const colIndex = cellColumnIndex(cell);

      const colgroupExisting = dom.select("colgroup", table)[0];
      const existingCol = colgroupExisting
        ? dom.select("col", colgroupExisting)[colIndex]
        : null;

      editor.windowManager.open({
        title: "Oszlop szélessége",
        body: [
          {
            type: "textbox",
            name: "width",
            label: "Szélesség (pl. 150px vagy 20%)",
            value: existingCol ? dom.getStyle(existingCol, "width") || "" : "",
          },
        ],
        onsubmit: function (e) {
          const width = (e.data.width || "").trim();
          if (!width) return;

          runEdit(() => {
            dom.setStyle(table, "table-layout", "fixed");
            const colgroup = ensureColgroup(table);
            const col = dom.select("col", colgroup)[colIndex];
            if (col) dom.setStyle(col, "width", width);
          });
        },
      });
    };

    const rowHeightDialog = (cell) => {
      const row = getRow(cell);
      if (!row) return;

      editor.windowManager.open({
        title: "Sor magassága",
        body: [
          {
            type: "textbox",
            name: "height",
            label: "Magasság (pl. 40px)",
            value: dom.getStyle(row, "height") || "",
          },
        ],
        onsubmit: function (e) {
          const height = (e.data.height || "").trim();
          if (!height) return;
          runEdit(() => dom.setStyle(row, "height", height));
        },
      });
    };

    // Mindig elérhető: új táblázat bárhová beszúrható, függetlenül attól, hogy a
    // kurzor épp egy meglévő táblázatban van-e.
    editor.addButton("szeducate_table_insert", {
      icon: "table",
      tooltip: "Táblázat beszúrása",
      onclick: insertTableDialog,
    });

    // Minden parancs a KATTINTÁS pillanatában lekérdezi, hol áll a kurzor - ha nincs
    // épp táblázat-cellában, egyértelmű üzenetet kap ahelyett, hogy csendben nem
    // történne semmi. (Szándékosan NEM próbáljuk a gombot magát az inicializáláskor
    // vagy "nodechange"-re dinamikusan le/felszürkíteni - az egy korábbi verzióban az
    // egész szerkesztő beindulását megakasztotta, ha a TinyMCE kijelölés-kezelése még
    // nem volt teljesen kész abban a pillanatban.)
    const withCell = (fn) => () => {
      const cell = getCell();
      if (!cell) {
        window.alert("Előbb kattints egy táblázat egyik cellájába!");
        return;
      }
      fn(cell);
    };

    // Ha húzással több cella van kijelölve, azokra dolgozik; egyébként az egy aktív
    // cellára esik vissza - így a "Cella tulajdonságai" egyszerre is használható.
    const withCells = (fn) => () => {
      if (selectedCells.length > 1) {
        fn(selectedCells.slice());
        return;
      }
      const cell = getCell();
      if (!cell) {
        window.alert(
          "Előbb kattints egy táblázat egyik cellájába, vagy jelölj ki (húzással) egy cellatartományt!",
        );
        return;
      }
      fn([cell]);
    };

    editor.addButton("szeducate_table_edit", {
      type: "menubutton",
      text: "Táblázat szerkesztése",
      tooltip: "Táblázat szerkesztése",
      menu: [
        {
          text: "Sor beszúrása fölé",
          onclick: withCell((cell) => insertRow(cell, true)),
        },
        {
          text: "Sor beszúrása alá",
          onclick: withCell((cell) => insertRow(cell, false)),
        },
        { text: "Sor másolása", onclick: withCell(duplicateRow) },
        { text: "Sor törlése", onclick: withCell(deleteRow) },
        { text: "Sor magassága...", onclick: withCell(rowHeightDialog) },
        { text: "-" },
        {
          text: "Oszlop beszúrása elé",
          onclick: withCell((cell) => insertColumn(cell, true)),
        },
        {
          text: "Oszlop beszúrása mögé",
          onclick: withCell((cell) => insertColumn(cell, false)),
        },
        { text: "Oszlop másolása", onclick: withCell(duplicateColumn) },
        { text: "Oszlop törlése", onclick: withCell(deleteColumn) },
        { text: "Oszlop szélessége...", onclick: withCell(columnWidthDialog) },
        { text: "-" },
        {
          text: "Egyesítés a jobb oldali cellával",
          onclick: withCell(mergeRight),
        },
        {
          text: "Egyesítés az alatta lévő cellával",
          onclick: withCell(mergeDown),
        },
        {
          text: "Kijelölt cellák egyesítése (húzd ki előbb a tartományt)",
          onclick: mergeSelectedCells,
        },
        { text: "Cella felosztása", onclick: withCell(splitCell) },
        { text: "-" },
        {
          text: "Fejléc sor be/kikapcsolása",
          onclick: withCell(toggleHeaderRow),
        },
        {
          text: "Cella(k) tulajdonságai...",
          onclick: withCells(cellPropertiesDialog),
        },
        {
          text: "Táblázat tulajdonságai...",
          onclick: withCell(tablePropertiesDialog),
        },
        { text: "-" },
        { text: "Táblázat törlése", onclick: withCell(deleteTable) },
      ],
    });
  });
};

// Az alap (nem stílusozott) szöveg a frontenden Montserrat 16px: ezért ez az első a
// listában, és a szerkesztő törzse is ezt használja - így az alap szöveg nem kap felesleges
// inline stílust, csak a tényleges eltérés.
const SZ_FONT_FORMATS =
  "Montserrat=Montserrat,sans-serif;" +
  "Arial=arial,helvetica,sans-serif;" +
  "Georgia=georgia,serif;" +
  "Times New Roman='times new roman',times,serif;" +
  "Verdana=verdana,geneva,sans-serif;" +
  "Courier New='courier new',courier,monospace";
const SZ_FONT_SIZES = "12px 14px 16px 18px 20px 24px 28px 32px";

// Sorkizárt igazítás, az utolsó sor középre zárva. A TinyMCE-ben nincs ilyen beépített
// gomb, ezért a blokk(ok)ra két inline stílust teszünk: text-align:justify +
// text-align-last:center. A frontenden a wp_kses_post alapból kidobná a text-align-last-ot,
// ezért a dynamic tag külön engedélyezi (lásd SZEducate_Dynamic_Tag).
// A többi igazítás-parancs (balra/közép/jobbra/sorkizárt) törli a text-align-last-ot,
// különben a "sima" sorkizárt vagy a balra igazítás mellett is megmaradna az utolsó sor középre zárása.
const registerJustifyLastCenterButton = (editor) => {
  const isJustifyLastCenter = (block) =>
    !!block &&
    block.style.textAlign === "justify" &&
    block.style.textAlignLast === "center";

  const runEdit = (fn) => {
    editor.undoManager.transact(fn);
    editor.fire("change");
  };

  editor.addButton("szeducate_justify_last_center", {
    text: "Sorkizárt (utolsó sor középen)",
    tooltip: "Sorkizárt, az utolsó sor középre igazítva",
    onclick: function () {
      const blocks = editor.selection.getSelectedBlocks();
      if (!blocks.length) return;
      const turnOff = blocks.every(isJustifyLastCenter);
      runEdit(() => {
        blocks.forEach((block) => {
          editor.dom.setStyle(block, "textAlign", turnOff ? null : "justify");
          editor.dom.setStyle(
            block,
            "textAlignLast",
            turnOff ? null : "center",
          );
        });
      });
    },
    onPostRender: function () {
      const button = this;
      editor.on("NodeChange", () => {
        const block = editor.dom.getParent(
          editor.selection.getStart(),
          "p,h1,h2,h3,h4,h5,h6,div,li,td,th,blockquote,pre",
        );
        button.active(isJustifyLastCenter(block));
      });
    },
  });

  editor.on("ExecCommand", (e) => {
    if (!/^Justify(Left|Center|Right|Full)$/i.test(e.command)) return;
    const stale = editor.selection
      .getSelectedBlocks()
      .filter((block) => block.style.textAlignLast);
    if (!stale.length) return;
    runEdit(() => {
      stale.forEach((block) =>
        editor.dom.setStyle(block, "textAlignLast", null),
      );
    });
  });
};

const WysiwygControl = ({
  label,
  fieldKey,
  value,
  isReadonly,
  helpText,
  onChange,
}) => {
  const editorId = useRef(
    `wysiwyg_${fieldKey}_${Math.random().toString(36).substr(2, 9)}`,
  ).current;

  useEffect(() => {
    if (window.wp && window.wp.editor) {
      registerSzeducateTablePlugin();

      window.wp.editor.initialize(editorId, {
        tinymce: {
          readonly: isReadonly ? 1 : 0,
          plugins: "paste,lists,link,textcolor,colorpicker,szeducate_table",
          // Két sorra bontva: a betűtípus/méret legördülők miatt egy sorban már nem férne el.
          toolbar1:
            "formatselect,fontselect,fontsizeselect,bold,italic,underline,forecolor,backcolor",
          toolbar2:
            "alignleft,aligncenter,alignright,alignjustify,szeducate_justify_last_center,bullist,numlist,link,unlink,szeducate_table_insert,szeducate_table_edit",
          // Az első elem (Montserrat) az alapértelmezett: ezt a szerkesztő törzse is
          // használja (lásd content_style), így a legördülő alapból "Montserrat"-ot mutat.
          font_formats: SZ_FONT_FORMATS,
          fontsize_formats: SZ_FONT_SIZES,
          // A húzással kijelölt táblázat-cellák vizuális kiemelése (lásd a
          // szeducate_table plugin egér-figyelését) + az alap betűtípus/méret (Montserrat 16px).
          content_style:
            "body{font-family:Montserrat,sans-serif;font-size:16px;}" +
            ".szeducate-cell-selected{background-color:rgba(34,113,177,0.25) !important;outline:1px solid #2271b1;}",
          setup: function (editor) {
            registerJustifyLastCenterButton(editor);

            // Csak a "change" eseményre figyelünk, NEM a "keyup"-ra is - a keyup
            // minden billentyűre lefut, a nyílgombokkal való puszta navigációra is
            // (tényleges tartalomváltozás nélkül), ami feleslegesen "módosítottnak"
            // jelölte a mezőt. A "change" a TinyMCE saját, tartalom-alapú piszkos-
            // jelzése - csak akkor tüzel, ha valóban változott valami.
            editor.on("change", function () {
              if (!isReadonly) onChange(fieldKey, editor.getContent());
            });
          },
        },
        quicktags: !isReadonly,
        mediaButtons: !isReadonly,
      });
    }
    return () => {
      if (window.wp && window.wp.editor) window.wp.editor.remove(editorId);
    };
  }, []);

  return (
    <div
      style={{
        opacity: isReadonly ? 0.7 : 1,
        pointerEvents: isReadonly ? "none" : "auto",
      }}>
      <div style={{ marginBottom: "4px" }}>{label}</div>
      <HelpTextUi text={helpText} />
      <div
        style={{
          border: "1px solid #ddd",
          borderRadius: "4px",
          overflow: "hidden",
        }}>
        <textarea
          id={editorId}
          defaultValue={value || ""}
          style={{ width: "100%", minHeight: "220px", display: "block" }}
          disabled={isReadonly}></textarea>
      </div>
    </div>
  );
};

const LinksControl = ({
  label,
  fieldKey,
  value,
  isReadonly,
  helpText,
  onChange,
}) => {
  const links = Array.isArray(value) ? value : [];
  const addLink = () => onChange(fieldKey, [...links, { title: "", url: "" }]);
  const removeLink = (index) =>
    onChange(
      fieldKey,
      links.filter((_, i) => i !== index),
    );
  const updateLink = (index, key, val) => {
    const newLinks = [...links];
    newLinks[index][key] = val;
    onChange(fieldKey, newLinks);
  };
  return (
    <div>
      <div style={{ marginBottom: "4px" }}>{label}</div>
      <HelpTextUi text={helpText} />

      {links.length === 0 ? (
        <EmptyStateRow>Még nincs hozzáadva egyetlen link sem.</EmptyStateRow>
      ) : (
        links.map((link, index) => (
          <div
            key={index}
            style={{
              display: "flex",
              gap: "10px",
              marginBottom: "10px",
              alignItems: "center",
            }}>
            <div
              style={{
                width: "24px",
                color: "#a7aaad",
                fontSize: "12px",
                textAlign: "right",
                flexShrink: 0,
              }}>
              {index + 1}.
            </div>
            <div style={{ flex: 1 }}>
              <TextControl
                placeholder="Gomb szövege"
                value={link.title}
                onChange={(v) => updateLink(index, "title", v)}
                disabled={isReadonly}
                style={{ marginBottom: 0 }}
              />
            </div>
            <div style={{ flex: 2 }}>
              <TextControl
                placeholder="URL (https://...)"
                type="url"
                value={link.url}
                onChange={(v) => updateLink(index, "url", v)}
                disabled={isReadonly}
                style={{ marginBottom: 0 }}
              />
            </div>
            {!isReadonly && (
              <Button
                isDestructive
                isSmall
                onClick={() => removeLink(index)}
                label="Link eltávolítása">
                Törlés
              </Button>
            )}
          </div>
        ))
      )}

      {!isReadonly && (
        <Button isSecondary onClick={addLink} style={{ marginTop: "6px" }}>
          + Link hozzáadása
        </Button>
      )}
    </div>
  );
};

// A "richtext" repeater al-mező megjelenítésekor / előnézetekor engedélyezett HTML.
// A frontend (SZEducate_Repeater_Widget) wp_kses-e ugyanezt a listát tükrözi - itt
// csak azért sanitizálunk, hogy a szerkesztői előnézet ne tudjon k/pl. script/ befutni.
const richTextPreviewSafe = (html) => {
  const allowed = /^(a|strong|b|em|i|br)$/i;
  const tmp = document.createElement("div");
  tmp.innerHTML = String(html || "");
  const walk = (node) => {
    Array.prototype.slice.call(node.childNodes).forEach((child) => {
      if (child.nodeType === 1) {
        if (!allowed.test(child.tagName)) {
          // Előbb kitakarítjuk a belsejét, csak utána bontjuk ki - különben egy
          // tiltott elembe ágyazott <a href="javascript:..."> átcsúszna szűretlenül.
          walk(child);
          while (child.firstChild) node.insertBefore(child.firstChild, child);
          node.removeChild(child);
          return;
        }
        Array.prototype.slice.call(child.attributes).forEach((attr) => {
          const keep =
            child.tagName.toLowerCase() === "a" &&
            attr.name.toLowerCase() === "href" &&
            /^(https?:|mailto:|tel:|\/|#)/i.test(attr.value.trim());
          if (!keep) child.removeAttribute(attr.name);
        });
        if (child.tagName.toLowerCase() === "a") {
          child.setAttribute("target", "_blank");
          child.setAttribute("rel", "noopener noreferrer");
        }
        walk(child);
      } else if (child.nodeType !== 3) {
        node.removeChild(child);
      }
    });
  };
  walk(tmp);
  return tmp.innerHTML;
};

// Hosszúszöveg, amibe a "Link beszúrása" gomb a kijelölt szövegre <a> tag-et tesz.
// A tárolt érték korlátozott HTML; a végleges szűrés a frontenden (wp_kses) történik.
const RichTextCellControl = ({ value, onChange, disabled }) => {
  const taRef = useRef(null);
  const str = typeof value === "string" ? value : "";

  const insertLink = () => {
    const ta = taRef.current;
    if (!ta) return;
    const start = ta.selectionStart;
    const end = ta.selectionEnd;
    const selected = str.slice(start, end);
    const raw = window.prompt("Add meg a hivatkozás címét (URL):", "https://");
    if (!raw) return;
    const url = /^(https?:|mailto:|tel:|\/|#)/i.test(raw.trim())
      ? raw.trim()
      : "https://" + raw.trim();
    const linkText = (selected || url)
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;");
    const html =
      '<a href="' +
      url.replace(/"/g, "&quot;") +
      '" target="_blank" rel="noopener noreferrer">' +
      linkText +
      "</a>";
    const next = str.slice(0, start) + html + str.slice(end);
    onChange(next);
    setTimeout(() => {
      ta.focus();
      const pos = start + html.length;
      ta.setSelectionRange(pos, pos);
    }, 0);
  };

  const preview = str ? richTextPreviewSafe(str) : "";

  return (
    <div>
      <textarea
        ref={taRef}
        value={str}
        disabled={disabled}
        rows={3}
        onChange={(e) => onChange(e.target.value)}
        style={{
          width: "100%",
          fontSize: "13px",
          padding: "8px",
          border: "1px solid #757575",
          borderRadius: "2px",
          fontFamily: "inherit",
          boxSizing: "border-box",
        }}
      />
      {!disabled && (
        <div
          style={{
            display: "flex",
            gap: "8px",
            alignItems: "center",
            flexWrap: "wrap",
            marginTop: "4px",
          }}>
          <Button isSecondary isSmall onClick={insertLink}>
            Link beszúrása
          </Button>
          <span style={{ fontSize: "11px", color: "#8c8f94" }}>
            Jelöld ki a szöveget, majd kattints ide. Megjelenítéskor a link, a
            félkövér (&lt;strong&gt;) és a dőlt (&lt;em&gt;) marad meg.
          </span>
        </div>
      )}
      {preview && (
        <div
          style={{
            fontSize: "12px",
            color: "#50575e",
            marginTop: "4px",
            paddingLeft: "8px",
            borderLeft: "2px solid #dcdcde",
          }}>
          <span style={{ color: "#8c8f94" }}>Előnézet: </span>
          <span dangerouslySetInnerHTML={{ __html: preview }} />
        </div>
      )}
    </div>
  );
};

// "image" repeater al-mező: kompakt kép-cella. A kiválasztott médium URL-jét tárolja
// (nem attachment ID-t) - ugyanúgy, mint a legfelső szintű ImageUploadControl, így a
// séma-tervező / Excel / vágólap / hotlink mind sima szövegként kezelheti.
const ImageCellControl = ({ value, onChange, disabled }) => {
  const url = typeof value === "string" ? value : "";
  const openMediaUploader = () => {
    if (disabled || !window.wp || !window.wp.media) return;
    const wpMedia = window.wp.media({
      title: "Kép kiválasztása vagy feltöltése",
      button: { text: "Kép használata" },
      multiple: false,
      library: { type: "image" },
    });
    wpMedia.on("select", () => {
      const attachment = wpMedia.state().get("selection").first().toJSON();
      onChange(attachment.url);
    });
    wpMedia.open();
  };
  return (
    <div style={{ display: "flex", alignItems: "center", gap: "10px" }}>
      <div
        onClick={openMediaUploader}
        title={disabled ? "" : "Kép kiválasztása"}
        style={{
          width: "64px",
          height: "48px",
          border: url ? "1px solid #dcdcde" : "1px dashed #c3c4c7",
          borderRadius: "4px",
          background: url ? "#fff" : "#fbfbfc",
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          cursor: disabled ? "default" : "pointer",
          overflow: "hidden",
          flexShrink: 0,
        }}>
        {url ? (
          <img
            src={url}
            alt="Előnézet"
            style={{ maxWidth: "100%", maxHeight: "100%", objectFit: "contain" }}
          />
        ) : (
          <span style={{ color: "#a7aaad", fontSize: "11px" }}>Nincs kép</span>
        )}
      </div>
      {!disabled && (
        <div style={{ display: "flex", flexDirection: "column", gap: "4px" }}>
          <Button isSecondary isSmall onClick={openMediaUploader}>
            {url ? "Csere" : "Kép választása"}
          </Button>
          {url && (
            <Button isDestructive isLink onClick={() => onChange("")}>
              Eltávolítás
            </Button>
          )}
        </div>
      )}
    </div>
  );
};

// --- Táblázatos szerkesztő: sor / táblázat vágólapra másolása és beillesztése ---
// A használat: két böngészőlapon két szak nyitva, az egyikről a másikra a
// vágólapon (JSON-string) átvihető egy sor vagy az egész táblázat, minden
// értékkel. A "__szeducate" marker mezőből ismerjük fel, hogy tényleg SZEducate
// táblázat-adat van a vágólapon, és nem próbálunk vakon bármilyen JSON-t beolvasni.
const SZ_CLIP_MARKER = "szeducate-repeater-v1";

// Csak az al-mező-kulcsoknak megfelelő értékeket tartjuk meg, a többit eldobjuk;
// a hiányzó al-mezőket a típusuknak megfelelő üres értékkel pótoljuk - így egy
// kicsit eltérő sémájú másik szak sora is baj nélkül beilleszthető.
const coerceRepeaterRow = (row, subFields) => {
  const out = {};
  subFields.forEach((sf) => {
    const v = row ? row[sf.key] : undefined;
    if (sf.type === "repeater") {
      // Mély másolat: a duplikált / beillesztett sor ne ossza meg a beágyazott
      // lista tömbjét az eredetivel (a séma max. 1 szint mélységet enged, sima adat).
      out[sf.key] = Array.isArray(v) ? JSON.parse(JSON.stringify(v)) : [];
    } else if (sf.type === "boolean") {
      out[sf.key] = toBoolValue(v);
    } else if (v === undefined || v === null || typeof v === "object") {
      out[sf.key] = "";
    } else {
      out[sf.key] = v;
    }
  });
  return out;
};

const buildClipText = (kind, field, subFields, rowsArr) => {
  return JSON.stringify({
    __szeducate: SZ_CLIP_MARKER,
    kind, // "row" | "table"
    fieldKey: field.key,
    fieldLabel: typeof field.label === "string" ? field.label : "",
    subKeys: subFields.map((sf) => sf.key),
    rows: rowsArr.map((r) => coerceRepeaterRow(r || {}, subFields)),
  });
};

const writeClipText = async (text) => {
  try {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      await navigator.clipboard.writeText(text);
      return true;
    }
  } catch (e) {}
  try {
    const ta = document.createElement("textarea");
    ta.value = text;
    ta.style.position = "fixed";
    ta.style.top = "-1000px";
    ta.style.opacity = "0";
    document.body.appendChild(ta);
    ta.focus();
    ta.select();
    const ok = document.execCommand("copy");
    document.body.removeChild(ta);
    if (ok) return true;
  } catch (e) {}
  // Végső tartalék (pl. nem biztonságos kontextus): a felhasználó maga másol.
  window.prompt(
    "Másold ki ezt (Ctrl+C), a másik lapon a beillesztő gombbal illeszd be:",
    text,
  );
  return true;
};

const readClipText = async () => {
  try {
    if (navigator.clipboard && navigator.clipboard.readText) {
      const t = await navigator.clipboard.readText();
      if (t && t.trim()) return t;
    }
  } catch (e) {}
  // A Firefox nem engedi a readText-et weboldalnak - kézi beillesztés prompttal.
  return (
    window.prompt(
      "Illeszd be ide a másik lapon kimásolt sort/táblázatot (Ctrl+V):",
      "",
    ) || ""
  );
};

const parseClipText = (text) => {
  let obj;
  try {
    obj = JSON.parse(String(text).trim());
  } catch (e) {
    return {
      error:
        "A vágólap tartalma nem értelmezhető. Előbb másolj ki egy sort vagy táblázatot a másik lapon.",
    };
  }
  if (!obj || obj.__szeducate !== SZ_CLIP_MARKER || !Array.isArray(obj.rows)) {
    return {
      error:
        "A vágólapon nincs SZEducate sor vagy táblázat. Előbb másolj ki egyet a másik lapon.",
    };
  }
  return {
    kind: obj.kind === "table" ? "table" : "row",
    fieldKey: typeof obj.fieldKey === "string" ? obj.fieldKey : "",
    fieldLabel: typeof obj.fieldLabel === "string" ? obj.fieldLabel : "",
    rows: obj.rows,
  };
};

const RepeaterControl = ({
  label,
  field,
  value,
  isReadonly,
  helpText,
  onChange,
}) => {
  const rows = Array.isArray(value) ? value : [];
  const subFields = field.sub_fields || [];
  // A séma-tervező legfeljebb egy szintig engedi a beágyazott listát (repeater
  // al-mezőn belüli repeater), ezért ez a lapos táblázatos nézet helyett kártyás
  // elrendezésre vált, hogy a beágyazott lista ne egy táblázat-cellába zsúfolódjon.
  const hasNestedRepeater = subFields.some((sf) => sf.type === "repeater");
  // Kártyás (soronkénti, "rekord") nézetre váltunk akkor is, ha sok az oszlop
  // (pl. Variánsok: nyelv/finanszírozás/ár típusa/összeg/szakosodás - egy lapos
  // sorba már nem fér ki), vagy ha van hosszúszöveg/linkelhető oszlop, amit egy
  // szűk táblázat-cellába zsúfolni olvashatatlan.
  const flatColumns = subFields.filter((sf) => sf.type !== "repeater");
  const hasLongTextColumn = subFields.some(
    (sf) => sf.type === "textarea" || sf.type === "richtext",
  );
  const useStackedLayout =
    hasNestedRepeater || hasLongTextColumn || flatColumns.length > 4;

  const makeEmptyRow = () => {
    const newRow = {};
    subFields.forEach(
      (sf) => (newRow[sf.key] = sf.type === "repeater" ? [] : ""),
    );
    return newRow;
  };
  const addRow = () => onChange(field.key, [...rows, makeEmptyRow()]);
  const insertEmptyRowBelow = (index) =>
    onChange(field.key, [
      ...rows.slice(0, index + 1),
      makeEmptyRow(),
      ...rows.slice(index + 1),
    ]);
  const removeRow = (index) =>
    onChange(
      field.key,
      rows.filter((_, i) => i !== index),
    );
  const updateRow = (index, sfKey, val) => {
    const newRows = rows.map((row, i) =>
      i === index ? { ...row, [sfKey]: val } : row,
    );
    onChange(field.key, newRows);
  };

  // Vágólap-műveletek visszajelzése (2-3 mp-ig látszó rövid szöveg a gombsor mellett).
  const [clipMsg, setClipMsg] = useState(null); // { type: "ok" | "err", text }
  const clipTimer = useRef(null);
  const flashClip = (type, text) => {
    setClipMsg({ type, text });
    if (clipTimer.current) window.clearTimeout(clipTimer.current);
    clipTimer.current = window.setTimeout(() => setClipMsg(null), 3500);
  };
  useEffect(
    () => () => {
      if (clipTimer.current) window.clearTimeout(clipTimer.current);
    },
    [],
  );

  const copyRow = async (index) => {
    await writeClipText(buildClipText("row", field, subFields, [rows[index]]));
    flashClip("ok", "Sor a vágólapra másolva. A másik lapon: „Sor beillesztése”.");
  };
  const duplicateRow = (index) => {
    const clone = coerceRepeaterRow(rows[index] || {}, subFields);
    onChange(field.key, [
      ...rows.slice(0, index + 1),
      clone,
      ...rows.slice(index + 1),
    ]);
  };
  const copyTable = async () => {
    if (rows.length === 0) {
      flashClip("err", "Nincs másolható sor.");
      return;
    }
    await writeClipText(buildClipText("table", field, subFields, rows));
    flashClip("ok", `Táblázat a vágólapra másolva (${rows.length} sor).`);
  };
  // mode: "append" (a végére fűz) | "replace" (teljes csere) |
  //       "below" (a megadott sor alá szúrja be – atIndex kötelező)
  const pasteRows = async (mode, atIndex) => {
    const text = await readClipText();
    if (!text) return;
    const parsed = parseClipText(text);
    if (parsed.error) {
      flashClip("err", parsed.error);
      return;
    }
    if (parsed.fieldKey && parsed.fieldKey !== field.key) {
      const label = parsed.fieldLabel ? ` („${parsed.fieldLabel}”)` : "";
      if (
        !window.confirm(
          `A vágólap tartalma másik mezőből származik${label}. Biztosan ide illeszted be?`,
        )
      ) {
        return;
      }
    }
    const incoming = parsed.rows.map((r) => coerceRepeaterRow(r || {}, subFields));
    if (incoming.length === 0) {
      flashClip("err", "A vágólapon üres a táblázat.");
      return;
    }
    if (mode === "replace") {
      if (
        rows.length > 0 &&
        !window.confirm(
          `Lecseréli a jelenlegi ${rows.length} sort a vágólap ${incoming.length} sorára?`,
        )
      ) {
        return;
      }
      onChange(field.key, incoming);
      flashClip("ok", `Táblázat beillesztve (${incoming.length} sor).`);
    } else if (mode === "below") {
      onChange(field.key, [
        ...rows.slice(0, atIndex + 1),
        ...incoming,
        ...rows.slice(atIndex + 1),
      ]);
      flashClip(
        "ok",
        incoming.length === 1
          ? "1 sor beillesztve a kijelölt alá."
          : `${incoming.length} sor beillesztve a kijelölt alá.`,
      );
    } else {
      onChange(field.key, [...rows, ...incoming]);
      flashClip(
        "ok",
        incoming.length === 1
          ? "1 sor beillesztve a végére."
          : `${incoming.length} sor beillesztve a végére.`,
      );
    }
  };

  const rowActionButtons = (index) => (
    <>
      <Button
        isSecondary
        isSmall
        onClick={() => copyRow(index)}
        label="A sor másolása a vágólapra (átvitel másik laphoz)">
        Másolás
      </Button>
      <Button
        isSecondary
        isSmall
        onClick={() => duplicateRow(index)}
        label="A sor másolatának beszúrása közvetlenül alá">
        Duplikálás
      </Button>
      <Button
        isSecondary
        isSmall
        onClick={() => insertEmptyRowBelow(index)}
        label="Új üres sor beszúrása közvetlenül alá">
        Üres sor alá
      </Button>
      <Button
        isSecondary
        isSmall
        onClick={() => pasteRows("below", index)}
        label="A vágólap sorának/sorainak beszúrása közvetlenül alá">
        Beillesztés alá
      </Button>
      <Button
        isDestructive
        isSmall
        onClick={() => removeRow(index)}
        label="Sor eltávolítása">
        &times;
      </Button>
    </>
  );

  const renderCellControl = (sf, row, index) => {
    if (PRICE_LIKE_SUBFIELD_KEYS.includes(sf.key) && isStateFundedRow(row)) {
      return (
        <span
          style={{
            display: "inline-block",
            fontSize: "12px",
            fontStyle: "italic",
            color: "#8a6100",
          }}>
          Nem szükséges (Állami)
        </span>
      );
    }
    if (sf.type === "boolean") {
      return (
        <ToggleControl
          checked={toBoolValue(row[sf.key])}
          onChange={(v) => updateRow(index, sf.key, v)}
          disabled={isReadonly}
        />
      );
    }
    if (sf.type === "select") {
      return (
        <SelectControl
          value={row[sf.key] || ""}
          options={parseOptions(sf.options)}
          onChange={(v) => updateRow(index, sf.key, v)}
          disabled={isReadonly}
          style={{ marginBottom: 0 }}
        />
      );
    }
    if (sf.type === "image") {
      return (
        <ImageCellControl
          value={row[sf.key]}
          disabled={isReadonly}
          onChange={(v) => updateRow(index, sf.key, v)}
        />
      );
    }
    if (sf.type === "richtext") {
      return (
        <RichTextCellControl
          value={row[sf.key]}
          disabled={isReadonly}
          onChange={(v) => updateRow(index, sf.key, v)}
        />
      );
    }
    if (sf.type === "textarea") {
      return (
        <TextareaControl
          value={row[sf.key] || ""}
          rows={3}
          onChange={(v) => updateRow(index, sf.key, v)}
          disabled={isReadonly}
        />
      );
    }
    return (
      <TextControl
        type={
          sf.type === "number" ? "number" : sf.type === "url" ? "url" : "text"
        }
        value={row[sf.key] || ""}
        onChange={(v) => updateRow(index, sf.key, v)}
        disabled={isReadonly}
        style={{ marginBottom: 0 }}
      />
    );
  };

  // A Támogatási Táblázat widget a sorokat a frontenden automatikusan rendezi -
  // az itteni sorrend nem számít. A szerkesztőt erről a Munkarend csoportok mezőnél
  // tájékoztatjuk (ott vannak a variánsok), hogy ne pepecseljen kézi sorrenddel.
  const isMunkarendGroups = field.key === "munkarend_csoportok";

  return (
    <div style={{ opacity: isReadonly ? 0.7 : 1 }}>
      <div style={{ marginBottom: "4px" }}>{label}</div>
      <HelpTextUi text={helpText} />
      {isMunkarendGroups && (
        <div
          style={{
            fontSize: "12px",
            color: "#50575e",
            background: "#f0f6fc",
            border: "1px solid #c8d8e8",
            borderRadius: "4px",
            padding: "8px 10px",
            marginBottom: "10px",
            lineHeight: 1.5,
          }}>
          <strong>Sorrend:</strong> a Támogatási Táblázat widget a sorokat
          automatikusan rendezi &ndash; szak / szakosodás ABC-sorrend, azon belül
          előbb az állami, majd az önköltséges, a magyar nyelvű változat előre.
          Az itt megadott sorrend a megjelenítést nem befolyásolja.
        </div>
      )}
      <div
        style={{
          marginTop: "10px",
          paddingTop: "12px",
          borderTop: "1px solid #eceef0",
          overflowX: useStackedLayout ? "visible" : "auto",
        }}>
        {rows.length === 0 ? (
          <EmptyStateRow>Még nincs hozzáadva egyetlen sor sem.</EmptyStateRow>
        ) : useStackedLayout ? (
          <div
            style={{ display: "flex", flexDirection: "column", gap: "14px" }}>
            {rows.map((row, index) => (
              <div
                key={index}
                style={{
                  border: "1px solid #dcdcde",
                  borderRadius: "6px",
                  padding: "14px",
                  background: "#fbfbfc",
                }}>
                <div
                  style={{
                    display: "flex",
                    flexWrap: "wrap",
                    gap: "12px",
                    alignItems: "flex-end",
                  }}>
                  {subFields
                    .filter((sf) => sf.type !== "repeater")
                    .map((sf) => (
                      <div
                        key={sf.key}
                        style={{
                          flex:
                            sf.type === "textarea" || sf.type === "richtext"
                              ? "1 1 100%"
                              : "1 1 160px",
                          minWidth:
                            sf.type === "textarea" || sf.type === "richtext"
                              ? "100%"
                              : "140px",
                        }}>
                        <div
                          style={{
                            fontSize: "11px",
                            textTransform: "uppercase",
                            letterSpacing: "0.02em",
                            color: "#50575e",
                            marginBottom: "4px",
                          }}>
                          {sf.label}
                        </div>
                        {renderCellControl(sf, row, index)}
                      </div>
                    ))}
                  {!isReadonly && (
                    <div
                      style={{
                        display: "flex",
                        gap: "6px",
                        flexWrap: "wrap",
                        marginBottom: "2px",
                      }}>
                      {rowActionButtons(index)}
                    </div>
                  )}
                </div>
                {subFields
                  .filter((sf) => sf.type === "repeater")
                  .map((sf) => (
                    <div key={sf.key} style={{ marginTop: "12px" }}>
                      <RepeaterControl
                        label={sf.label}
                        field={sf}
                        value={row[sf.key]}
                        isReadonly={isReadonly}
                        onChange={(_key, newVal) =>
                          updateRow(index, sf.key, newVal)
                        }
                      />
                    </div>
                  ))}
              </div>
            ))}
          </div>
        ) : (
          <table style={{ width: "100%", borderCollapse: "collapse" }}>
            <thead>
              <tr>
                {subFields.map((sf) => (
                  <th
                    key={sf.key}
                    style={{
                      textAlign: "left",
                      padding: "8px",
                      borderBottom: "2px solid #ddd",
                      fontSize: "12px",
                      textTransform: "uppercase",
                      letterSpacing: "0.02em",
                      color: "#50575e",
                    }}>
                    {sf.label}
                  </th>
                ))}
                {!isReadonly && (
                  <th style={{ width: "1%", whiteSpace: "nowrap" }}></th>
                )}
              </tr>
            </thead>
            <tbody>
              {rows.map((row, index) => (
                <tr key={index}>
                  {subFields.map((sf) => (
                    <td
                      key={sf.key}
                      style={{
                        padding: "8px",
                        borderBottom: "1px solid #eee",
                      }}>
                      {renderCellControl(sf, row, index)}
                    </td>
                  ))}
                  {!isReadonly && (
                    <td
                      style={{
                        padding: "8px",
                        borderBottom: "1px solid #eee",
                      }}>
                      <div
                        style={{
                          display: "flex",
                          gap: "4px",
                          flexWrap: "wrap",
                          justifyContent: "flex-end",
                        }}>
                        {rowActionButtons(index)}
                      </div>
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        )}
        {!isReadonly && (
          <div
            style={{
              display: "flex",
              gap: "8px",
              flexWrap: "wrap",
              alignItems: "center",
              marginTop: "12px",
            }}>
            <Button isSecondary onClick={addRow}>
              + Sor hozzáadása
            </Button>
            <Button
              isSecondary
              onClick={() => pasteRows("append")}
              label="A vágólapon lévő sor(ok) hozzáfűzése a végére">
              Sor beillesztése
            </Button>
            <span
              style={{
                width: "1px",
                alignSelf: "stretch",
                background: "#dcdcde",
              }}
            />
            <Button
              isSecondary
              onClick={copyTable}
              label="Az egész táblázat a vágólapra">
              Táblázat másolása
            </Button>
            <Button
              isSecondary
              onClick={() => pasteRows("replace")}
              label="A táblázat teljes cseréje a vágólap tartalmára">
              Táblázat beillesztése
            </Button>
            {clipMsg && (
              <span
                style={{
                  fontSize: "12px",
                  color: clipMsg.type === "err" ? "#b32d2e" : "#1e7b34",
                }}>
                {clipMsg.text}
              </span>
            )}
          </div>
        )}
      </div>
    </div>
  );
};

const ImageUploadControl = ({
  label,
  fieldKey,
  value,
  isReadonly,
  helpText,
  onChange,
}) => {
  const openMediaUploader = () => {
    if (isReadonly) return;
    const wpMedia = window.wp.media({
      title: "Kép kiválasztása vagy feltöltése",
      button: { text: "Kép használata" },
      multiple: false,
    });
    wpMedia.on("select", () => {
      const attachment = wpMedia.state().get("selection").first().toJSON();
      onChange(fieldKey, attachment.url);
    });
    wpMedia.open();
  };
  return (
    <div style={{ opacity: isReadonly ? 0.7 : 1 }}>
      <div style={{ marginBottom: "4px" }}>{label}</div>
      <HelpTextUi text={helpText} />

      <div
        style={{
          display: "flex",
          alignItems: "center",
          gap: "16px",
          flexWrap: "wrap",
        }}>
        <div
          onClick={openMediaUploader}
          style={{
            width: "160px",
            height: "110px",
            border: value ? "1px solid #dcdcde" : "1px dashed #c3c4c7",
            borderRadius: "6px",
            background: value ? "#fff" : "#fbfbfc",
            display: "flex",
            alignItems: "center",
            justifyContent: "center",
            cursor: isReadonly ? "default" : "pointer",
            overflow: "hidden",
            flexShrink: 0,
          }}>
          {value ? (
            <img
              src={value}
              alt="Előnézet"
              style={{
                maxWidth: "100%",
                maxHeight: "100%",
                objectFit: "contain",
              }}
            />
          ) : (
            <span style={{ color: "#a7aaad", fontSize: "12px" }}>
              Nincs kép
            </span>
          )}
        </div>

        {!isReadonly && (
          <div style={{ display: "flex", flexDirection: "column", gap: "8px" }}>
            <Button isSecondary onClick={openMediaUploader}>
              {value ? "Kép cseréje" : "Kép feltöltése"}
            </Button>
            {value && (
              <Button
                isDestructive
                isLink
                onClick={() => onChange(fieldKey, "")}>
                Kép eltávolítása
              </Button>
            )}
          </div>
        )}
      </div>
    </div>
  );
};

const SZEducateEditor = () => {
  const {
    postId,
    nonce,
    restUrl,
    versionsUrl,
    lockUrl,
    currentUser,
    schema,
    permissions,
    existingTitle,
    existingData,
    ajaxUrl,
  } = window.szEducateData || {};

  // Az oldalbetöltéskori REST nonce lejárhat: az fk.sze.hu-n a Keycloak-munkamenet
  // lejártakor a WP kiléptet, a "Munkamenet lejárt" ablakban újra be lehet lépni, de
  // az új munkamenethez a RÉGI nonce már nem érvényes - minden mentés 403-mal bukott,
  // amíg valaki újra nem töltötte az oldalt (és ezzel el nem dobta a módosításait).
  // Ezért a nonce ref-ben él, és restFetch() szükség esetén újat kér hozzá.
  const nonceRef = useRef(nonce);

  const refreshNonce = () =>
    fetch(`${ajaxUrl || window.ajaxurl}?action=rest-nonce`, {
      credentials: "same-origin",
    })
      .then((res) => (res.ok ? res.text() : ""))
      .then((text) => {
        const fresh = (text || "").trim();
        // A WP sikeres válasza egy 10 karakteres hex nonce; bejelentkezés nélkül "0" jön.
        if (/^[a-f0-9]{10}$/i.test(fresh)) {
          nonceRef.current = fresh;
          return true;
        }
        return false;
      })
      .catch(() => false);

  // fetch() a mindig aktuális nonce-szal. Érvénytelen nonce-nál (403
  // rest_cookie_invalid_nonce) egyszer friss nonce-ot kér és újrapróbál; ha ez nem
  // sikerül, a bejelentkezés tényleg lejárt -> sessionExpired hibát dob.
  const restFetch = (url, options = {}, retried = false) =>
    fetch(url, {
      ...options,
      headers: { ...(options.headers || {}), "X-WP-Nonce": nonceRef.current },
    }).then(async (res) => {
      if (res.status !== 403 || retried) return res;
      const body = await res
        .clone()
        .json()
        .catch(() => null);
      if (!body || body.code !== "rest_cookie_invalid_nonce") return res;
      if (await refreshNonce()) return restFetch(url, options, true);
      const err = new Error("session_expired");
      err.sessionExpired = true;
      throw err;
    });

  // A WP Heartbeat (pl. a "Munkamenet lejárt" ablakból való újrabelépés után) friss
  // REST nonce-ot is küld - ha jön, átvesszük, így már az első mentés is sikerül.
  useEffect(() => {
    const $ = window.jQuery;
    if (!$) return undefined;
    const onTick = (event, data) => {
      if (data && data.rest_nonce) nonceRef.current = data.rest_nonce;
    };
    $(document).on("heartbeat-tick", onTick);
    return () => $(document).off("heartbeat-tick", onTick);
  }, []);

  const [title, setTitle] = useState(existingTitle || "");
  const [formData, setFormData] = useState(existingData || {});
  const [isSaving, setIsSaving] = useState(false);
  const [message, setMessage] = useState(null);
  const [errorField, setErrorField] = useState(null);
  const [jumpToTab, setJumpToTab] = useState(null);
  const [tabForceKey, setTabForceKey] = useState(0);
  const [lastSavedAt, setLastSavedAt] = useState(null);
  // Az utolsó SIKERTELEN mentés ideje: amíg be van állítva, a gomb alatt piros jelzés
  // mutatja, hogy a módosítások csak ezen a lapon vannak meg (nem a sárga "nem mentett").
  const [saveFailedAt, setSaveFailedAt] = useState(null);
  // Néhány mezőtípus (pl. WYSIWYG) nem kontrollált komponens - a saját belső állapotát
  // csak induláskor olvassa be, ezért egy programozott visszaállításnál (mező-reset vagy
  // verzió-visszaállítás) újra kell "kényszeríteni" a mountolását, hogy a látható tartalom
  // is frissüljön, ne csak a React state a háttérben. Ez a számláló szolgál erre.
  const [resetTick, setResetTick] = useState(0);

  const [versions, setVersions] = useState([]);
  const [versionsSource, setVersionsSource] = useState("hub");
  // A helyi tartalék-lista oka: "forbidden" (Hub 403), "not_synced", vagy egyéb (elérhetetlen Hub).
  const [versionsHubStatus, setVersionsHubStatus] = useState("");
  const [isLoadingVersions, setIsLoadingVersions] = useState(false);
  const [isRestoring, setIsRestoring] = useState(null);

  // Kliensek közötti szerkesztési zár állapota - ha egy MÁSIK kliensen valaki már
  // szerkeszti ugyanezt a (Hub-on ugyanahhoz a hub_id-hoz tartozó) Képzést.
  const [lockInfo, setLockInfo] = useState({
    locked: false,
    lockedByClient: "",
    lockedByUser: "",
  });

  const fieldRefs = useRef({});
  // A legutóbb MENTETT állapot (nem a jelenleg szerkesztett!) - ehhez viszonyítva
  // számoljuk ki, mely mezők változtak azóta, és ez a "dirty" jelző alapja is.
  const savedSnapshot = useRef({
    title: existingTitle || "",
    formData: existingData || {},
  });

  const actions = permissions?.actions || {
    create: true,
    edit: true,
    delete: false,
  };
  const isNewPost = !existingTitle;
  // A Hubtól kapott jogosultsági mátrix feltételei: a select/radio mezők csak az ezek
  // által nem tiltott értékeket kínálják fel (lásd src/allowed-options.js).
  const matrixConditions = permissions?.conditions;
  const globalReadonly = !isNewPost && !actions.edit;
  const canSave = isNewPost ? actions.create : actions.edit;
  const isLockedByOther = lockInfo.locked;
  // A jogosultsági és a "más éppen szerkeszti" korlátozás ugyanúgy csak-olvashatóvá
  // teszi a mezőket, csak a felhasználónak mutatott indoklás más - ezért ott, ahol
  // csak a viselkedés számít (nem a szöveg), ezt az összevont jelzőt használjuk.
  const effectiveReadonly = globalReadonly || isLockedByOther;

  const isDirty =
    JSON.stringify({ title, formData }) !==
    JSON.stringify(savedSnapshot.current);

  const isFieldChangedSinceSave = (key) =>
    JSON.stringify(formData[key] ?? null) !==
    JSON.stringify(savedSnapshot.current.formData[key] ?? null);

  const fetchVersions = () => {
    if (!postId || !versionsUrl) return;
    setIsLoadingVersions(true);
    restFetch(`${versionsUrl}?post_id=${postId}`)
      .then((res) => res.json())
      .then((data) => {
        if (data.success) {
          setVersions(data.versions || []);
          // A Hub-tól kapott előzmény minden klienst átfog; ha a Hub épp nem
          // elérhető, a végpont csak a helyi (erről a kliensről ismert) listával
          // tér vissza - ezt jelezzük is, hogy ne tűnjön hamisan teljesnek.
          setVersionsSource(data.source === "local" ? "local" : "hub");
          setVersionsHubStatus(data.hub_status || "");
        }
      })
      .catch(() => {})
      .finally(() => setIsLoadingVersions(false));
  };

  useEffect(() => {
    fetchVersions();
  }, [postId]);

  // Kliensek közötti szerkesztési zár: a szerkesztő megnyitásakor megpróbáljuk
  // megszerezni, majd amíg a lap nyitva van, rendszeresen megújítjuk (Hub-oldali
  // lejárati idő van mögötte, nincs explicit "elengedés" - egy bezárt/összeomlott
  // lap magától felszabadul, nem kell rá számítani, hogy lefut a leiratkozás).
  useEffect(() => {
    if (!postId || !lockUrl || !canSave) return;
    let cancelled = false;

    const acquireLock = () => {
      restFetch(lockUrl, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          post_id: postId,
          user: currentUser,
          action: "acquire",
        }),
      })
        .then((res) => res.json())
        .then((data) => {
          if (cancelled) return;
          setLockInfo({
            locked: !!(data && data.locked),
            lockedByClient: (data && data.locked_by_client) || "",
            lockedByUser: (data && data.locked_by_user) || "",
          });
        })
        .catch(() => {});
    };

    // A zár elengedése kilépéskor, hogy a többi kliens AZONNAL lássa a
    // felszabadulást, ne kelljen a Hub-oldali ~2,5 perces lejáratra várnia. Ez
    // egy rendes post.php oldal (nem SPA), tehát "kilépés" itt valódi böngésző-
    // navigáció/lapbezárás - ilyenkor a szokásos fetch() már nem biztos, hogy
    // lefut/befejeződik, ezért navigator.sendBeacon-t használunk, ami kifejezetten
    // erre az esetre való. A sendBeacon nem tud egyéni fejlécet (X-WP-Nonce)
    // küldeni, ezért a nonce-ot lekérdezés-paraméterként adjuk át - a WP REST API
    // a sütis hitelesítés nonce-ellenőrzésénél ezt is elfogadja, nem csak a fejlécet.
    const releaseLock = () => {
      const payload = JSON.stringify({
        post_id: postId,
        user: currentUser,
        action: "release",
      });
      const url = `${lockUrl}${
        lockUrl.indexOf("?") === -1 ? "?" : "&"
      }_wpnonce=${encodeURIComponent(nonceRef.current)}`;

      if (navigator.sendBeacon) {
        navigator.sendBeacon(
          url,
          new Blob([payload], { type: "application/json" }),
        );
      } else {
        fetch(url, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "X-WP-Nonce": nonceRef.current,
          },
          body: payload,
          keepalive: true,
        }).catch(() => {});
      }
    };

    acquireLock();
    const interval = setInterval(acquireLock, 60000);
    window.addEventListener("pagehide", releaseLock);
    window.addEventListener("beforeunload", releaseLock);

    return () => {
      cancelled = true;
      clearInterval(interval);
      window.removeEventListener("pagehide", releaseLock);
      window.removeEventListener("beforeunload", releaseLock);
      releaseLock();
    };
  }, [postId]);

  const handleRestoreVersion = (version) => {
    if (
      !window.confirm(
        `Biztosan betöltöd ezt a verziót (${new Date(
          version.edited_at.replace(" ", "T"),
        ).toLocaleString("hu-HU")}, módosította: ${
          version.edited_by
        })?\n\nA jelenlegi űrlap tartalma felülíródik, de MENTÉSIG semmi nem változik ténylegesen - utána még ellenőrizheted, mielőtt elmented.`,
      )
    ) {
      return;
    }

    setIsRestoring(version.id);
    restFetch(
      `${versionsUrl}/${version.id}?post_id=${postId}&source=${versionsSource}`,
    )
      .then((res) => res.json())
      .then((data) => {
        if (data.success) {
          setTitle(data.title);
          setFormData(data.course_data || {});
          setResetTick((t) => t + 1);
          setMessage({
            type: "warning",
            text: `Betöltve egy korábbi verzió (${new Date(
              data.edited_at.replace(" ", "T"),
            ).toLocaleString("hu-HU")}, ${
              data.edited_by
            }). Ellenőrizd az adatokat, majd mentsd el, ha megfelel!`,
          });
          window.scrollTo({ top: 0, behavior: "smooth" });
        } else {
          setMessage({
            type: "error",
            text: "Nem sikerült betölteni a verziót.",
          });
        }
      })
      .catch(() => {
        setMessage({
          type: "error",
          text: "Hálózati hiba a verzió betöltésekor.",
        });
      })
      .finally(() => setIsRestoring(null));
  };

  useEffect(() => {
    const handler = (e) => {
      if (!isDirty) return;
      e.preventDefault();
      e.returnValue = "";
      return "";
    };
    window.addEventListener("beforeunload", handler);
    return () => window.removeEventListener("beforeunload", handler);
  }, [isDirty]);

  useEffect(() => {
    if (!message || message.type !== "success") return;
    const t = setTimeout(() => setMessage(null), 6000);
    return () => clearTimeout(t);
  }, [message]);

  useEffect(() => {
    if (!errorField) return;
    const t = setTimeout(() => {
      const el = fieldRefs.current[errorField];
      if (el) el.scrollIntoView({ behavior: "smooth", block: "center" });
    }, 60);
    return () => clearTimeout(t);
  }, [errorField, tabForceKey]);

  useEffect(() => {
    if (!schema || !existingData) return;
    let needsMigration = false;
    const migratedData = { ...existingData };

    schema.forEach((group) => {
      if (group.fields) {
        group.fields.forEach((field) => {
          const val = migratedData[field.key];
          if (val !== undefined && val !== null && val !== "") {
            if (field.type === "repeater" && typeof val === "string") {
              // Régi sima szöveges / WYSIWYG mező repeaterré vált: a meglévő tartalmat
              // az első hosszúszöveg/linkelhető oszlopba tesszük (ha van ilyen - az
              // tudja HTML-ként megjeleníteni), különben az első oszlopba. Nem vész
              // el semmi, de a valós szétbontást kézzel kell befejezni.
              const subs = field.sub_fields || [];
              const targetCol =
                (
                  subs.find(
                    (sf) => sf.type === "richtext" || sf.type === "textarea",
                  ) ||
                  subs[0] || { key: "col1" }
                ).key;
              migratedData[field.key] = [{ [targetCol]: val }];
              needsMigration = true;
            } else if (field.type === "checkbox" && typeof val === "string") {
              migratedData[field.key] = reassembleSplitOptions(
                val.split(";").map((v) => v.trim()),
                field.options,
              );
              needsMigration = true;
            } else if (field.type === "checkbox" && Array.isArray(val)) {
              const fixed = reassembleSplitOptions(val, field.options);
              if (JSON.stringify(fixed) !== JSON.stringify(val)) {
                migratedData[field.key] = fixed;
                needsMigration = true;
              }
            } else if (field.type === "links" && typeof val === "string") {
              migratedData[field.key] = [
                {
                  title: "Kattints ide",
                  url: val.startsWith("http") ? val : "https://" + val,
                },
              ];
              needsMigration = true;
            }
          }
        });
      }
    });

    if (needsMigration) {
      setFormData(migratedData);
      savedSnapshot.current = {
        title: existingTitle || "",
        formData: migratedData,
      };
    }
  }, [schema]);

  const handleChange = (key, value) => {
    if (errorField === key) setErrorField(null);
    setFormData((prev) => ({ ...prev, [key]: value }));
  };

  // Új képzésnél, ha egy select/radio mezőre a mátrix pontosan egy értéket enged (pl. a
  // kliens csak az Osztatlan képzésekhez fér hozzá), azt előre kitöltjük - a felhasználónak
  // nincs mit választania, és a mentés sem utasíthatja el.
  useEffect(() => {
    if (!isNewPost || !matrixConditions) return;
    const prefill = {};
    (schema || []).forEach((group) => {
      (group.fields || []).forEach((f) => {
        if (!["select", "radio"].includes(f.type) || f.is_readonly) return;
        if (formData[f.key] !== undefined && formData[f.key] !== "") return;
        const only = onlyAllowedValue(parseOptions(f.options), matrixConditions, f.key);
        if (only) prefill[f.key] = only;
      });
    });
    if (Object.keys(prefill).length > 0) {
      setFormData((prev) => ({ ...prefill, ...prev }));
    }
    // Csak betöltéskor fut.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // Egy adott mező visszaállítása a legutóbb MENTETT értékére - nem az egész
  // formot, csak azt az egy mezőt érinti.
  const resetFieldToSaved = (key) => {
    if (errorField === key) setErrorField(null);
    setFormData((prev) => {
      const next = { ...prev };
      const savedVal = savedSnapshot.current.formData[key];
      if (savedVal === undefined) {
        delete next[key];
      } else {
        next[key] = savedVal;
      }
      return next;
    });
    setResetTick((t) => t + 1);
  };

  const ResetButton = ({ onClick, label = "Vissza" }) => (
    <button
      type="button"
      onClick={(e) => {
        e.preventDefault();
        e.stopPropagation();
        onClick();
      }}
      title="Visszaállítás az utoljára mentett értékre"
      style={{
        marginLeft: "6px",
        background: "none",
        border: "none",
        cursor: "pointer",
        color: "#8a6100",
        fontSize: "11px",
        fontWeight: 700,
        padding: 0,
        textDecoration: "underline",
        verticalAlign: "middle",
      }}>
      &#8634; {label}
    </button>
  );

  const renderField = (field) => {
    const value = formData[field.key] !== undefined ? formData[field.key] : "";
    const requiredMark = field.is_required ? (
      <span style={{ color: "#d63638", marginLeft: "4px" }}>*</span>
    ) : (
      ""
    );
    const isReadonly = !!field.is_readonly || effectiveReadonly;
    const isChanged = !isReadonly && isFieldChangedSinceSave(field.key);
    const readonlyMark = isReadonly ? (
      <span
        style={{
          color: "#787c82",
          fontSize: "10px",
          fontWeight: 700,
          textTransform: "uppercase",
          letterSpacing: "0.04em",
          marginLeft: "8px",
          padding: "2px 7px",
          borderRadius: "10px",
          background: "#eef0f1",
          border: "1px solid #dcdcde",
          verticalAlign: "middle",
        }}>
        Zárolva
      </span>
    ) : (
      ""
    );
    const changedMark = isChanged ? (
      <>
        <span
          style={{
            color: "#8a6100",
            fontSize: "10px",
            fontWeight: 700,
            textTransform: "uppercase",
            letterSpacing: "0.04em",
            marginLeft: "8px",
            padding: "2px 7px",
            borderRadius: "10px",
            background: "#fff2c9",
            border: "1px solid #f0dca0",
            verticalAlign: "middle",
          }}>
          Módosítva
        </span>
        <ResetButton onClick={() => resetFieldToSaved(field.key)} />
      </>
    ) : (
      ""
    );

    const labelWithRequired = (
      <span
        style={{
          fontWeight: 600,
          fontSize: "13px",
          color: "#1d2327",
          display: "inline-flex",
          alignItems: "center",
        }}>
        {field.label} {requiredMark} {readonlyMark} {changedMark}
      </span>
    );

    const helpStr = field.help_text || "";
    const isFilterableStr =
      field.is_filterable && !isReadonly ? "(Indexelt mező.)" : "";
    const combinedHelp = [helpStr, isFilterableStr].filter(Boolean).join(" ");

    let control = null;

    switch (field.type) {
      case "text":
      case "number":
      case "date":
      case "url":
      case "email":
        const isEmail = field.type === "email";
        const emailVal = value || "";
        const showEmailWarning =
          isEmail &&
          emailVal &&
          !emailVal.toLowerCase().trim().endsWith("@sze.hu");

        control = (
          <>
            <TextControl
              label={labelWithRequired}
              type={
                field.type === "date"
                  ? "date"
                  : field.type === "url"
                  ? "url"
                  : field.type === "email"
                  ? "email"
                  : field.type
              }
              value={value}
              onChange={(val) => handleChange(field.key, val)}
              help={combinedHelp}
              disabled={isReadonly}
            />
            {showEmailWarning && (
              <div
                style={{
                  color: "#856404",
                  backgroundColor: "#fff3cd",
                  padding: "8px 12px",
                  borderRadius: "4px",
                  fontSize: "12px",
                  marginTop: "10px",
                  border: "1px solid #ffeeba",
                }}>
                <strong>⚠️ Figyelem:</strong> Kérjük, lehetőség szerint
                hivatalos egyetemi email címet (@sze.hu végződéssel) adj meg!
              </div>
            )}
          </>
        );
        break;
      case "textarea":
        if (field.key === "kulcsszavak") {
          control = (
            <KeywordControl
              label={labelWithRequired}
              fieldKey={field.key}
              value={value}
              isReadonly={isReadonly}
              helpText={combinedHelp}
              onChange={handleChange}
            />
          );
        } else {
          control = (
            <TextareaControl
              label={labelWithRequired}
              value={value}
              help={combinedHelp}
              onChange={(val) => handleChange(field.key, val)}
              disabled={isReadonly}
            />
          );
        }
        break;
      case "wysiwyg":
        control = (
          <WysiwygControl
            key={`${field.key}-${resetTick}`}
            label={labelWithRequired}
            fieldKey={field.key}
            value={value}
            isReadonly={isReadonly}
            helpText={combinedHelp}
            onChange={handleChange}
          />
        );
        break;
      case "links":
        control = (
          <LinksControl
            label={labelWithRequired}
            fieldKey={field.key}
            value={value}
            isReadonly={isReadonly}
            helpText={combinedHelp}
            onChange={handleChange}
          />
        );
        break;
      case "repeater":
        control = (
          <RepeaterControl
            label={labelWithRequired}
            field={field}
            value={value}
            isReadonly={isReadonly}
            helpText={combinedHelp}
            onChange={handleChange}
          />
        );
        break;
      case "select":
        control = (
          <SelectControl
            label={labelWithRequired}
            value={value}
            options={filterAllowedOptions(
              parseOptions(field.options),
              matrixConditions,
              field.key,
              value,
            )}
            help={combinedHelp}
            onChange={(val) => handleChange(field.key, val)}
            disabled={isReadonly}
          />
        );
        break;
      case "radio":
        control = (
          <div
            style={{
              opacity: isReadonly ? 0.7 : 1,
              pointerEvents: isReadonly ? "none" : "auto",
            }}>
            <RadioControl
              label={labelWithRequired}
              selected={value}
              options={filterAllowedOptions(
                parseOptions(field.options),
                matrixConditions,
                field.key,
                value,
              ).filter((o) => o.value !== "")}
              help={combinedHelp}
              onChange={(val) => handleChange(field.key, val)}
              disabled={isReadonly}
            />
          </div>
        );
        break;
      case "boolean":
      case "true_false":
        control = (
          <ToggleControl
            label={labelWithRequired}
            checked={toBoolValue(value)}
            help={combinedHelp}
            onChange={(val) => handleChange(field.key, val)}
            disabled={isReadonly}
          />
        );
        break;
      case "checkbox":
        const chkOptions = field.options
          ? field.options
              .split(";")
              .map((o) => o.trim())
              .filter((o) => o !== "")
          : [];
        const selectedValues = Array.isArray(value)
          ? value
          : typeof value === "string" && value !== ""
          ? value.split(";").map((v) => v.trim())
          : [];
        const allowsCustomValue = CUSTOM_VALUE_CHECKBOX_KEYS.includes(field.key);
        // A séma-opciókon kívüli (korábban felvett) értékek: ezeket külön kirajzoljuk,
        // különben a szerkesztő nem mutatná, és nem is lehetne törölni őket.
        const customSelected = allowsCustomValue
          ? selectedValues.filter((v) => v !== "" && !chkOptions.includes(v))
          : [];
        control = (
          <div
            style={{
              opacity: isReadonly ? 0.7 : 1,
              pointerEvents: isReadonly ? "none" : "auto",
            }}>
            <div style={{ marginBottom: "4px" }}>{labelWithRequired}</div>
            <HelpTextUi text={combinedHelp} />
            <div
              style={{
                marginTop: "12px",
                display: "flex",
                flexDirection: "column",
                gap: "10px",
              }}>
              {chkOptions.length === 0 && customSelected.length === 0 ? (
                <EmptyStateRow>
                  Ehhez a mezőhöz nincsenek beállítva választható opciók.
                </EmptyStateRow>
              ) : (
                chkOptions.map((opt) => (
                  <CheckboxControl
                    key={opt}
                    label={opt}
                    checked={selectedValues.includes(opt)}
                    disabled={isReadonly}
                    onChange={(isChecked) => {
                      const newVal = isChecked
                        ? [...selectedValues, opt]
                        : selectedValues.filter((v) => v !== opt);
                      handleChange(field.key, newVal);
                    }}
                    style={{ marginBottom: 0 }}
                  />
                ))
              )}
              {customSelected.map((opt) => (
                <CheckboxControl
                  key={"custom-" + opt}
                  label={opt + " (egyéb)"}
                  checked
                  disabled={isReadonly}
                  onChange={() =>
                    handleChange(
                      field.key,
                      selectedValues.filter((v) => v !== opt),
                    )
                  }
                  style={{ marginBottom: 0 }}
                />
              ))}
              {allowsCustomValue && !isReadonly && (
                <CustomValueInput
                  selectedValues={selectedValues}
                  knownOptions={chkOptions}
                  onAdd={(v) =>
                    handleChange(field.key, [...selectedValues, v])
                  }
                />
              )}
            </div>
          </div>
        );
        break;
      case "image":
        control = (
          <ImageUploadControl
            label={labelWithRequired}
            fieldKey={field.key}
            value={value}
            isReadonly={isReadonly}
            helpText={combinedHelp}
            onChange={handleChange}
          />
        );
        break;
      default:
        // Ismeretlen/jövőbeli mezőtípus: soha ne tűnjön el csendben egy mező csak
        // mert a séma olyan típust kapott, amit ez a build még nem ismer - inkább
        // egy nyers szöveges szerkesztőt kap, egyértelmű figyelmeztetéssel.
        control = (
          <div>
            <TextControl
              label={labelWithRequired}
              value={
                typeof value === "string" ? value : JSON.stringify(value ?? "")
              }
              onChange={(val) => handleChange(field.key, val)}
              help={combinedHelp}
              disabled={isReadonly}
            />
            <div
              style={{
                color: "#856404",
                backgroundColor: "#fff3cd",
                padding: "6px 10px",
                borderRadius: "4px",
                fontSize: "12px",
                marginTop: "6px",
                border: "1px solid #ffeeba",
              }}>
              Ismeretlen mezőtípus (&quot;{field.type}&quot;) - nyers
              szövegszerkesztő jelenik meg helyette.
            </div>
          </div>
        );
    }

    if (!control) return null;

    const hasError = errorField === field.key;
    const compact = isCompactFieldType(field.type);

    // Minden mező saját, jól elkülönített "kártya" - a hátterük árnyalata jelzi a
    // mező jellegét (zárolt / összetett-tartalmú / normál), így első pillantásra
    // felismerhető a mintázat anélkül, hogy külön ikonokra lenne szükség.
    let cardBg = "#fff";
    let cardBorder = "#e2e4e7";
    if (hasError) {
      cardBg = "#fef7f7";
      cardBorder = "#e0a3a5";
    } else if (isChanged) {
      cardBg = "#fffbea";
      cardBorder = "#f0dca0";
    } else if (isReadonly) {
      cardBg = "#f6f7f7";
      cardBorder = "#dcdcde";
    } else if (!compact) {
      cardBg = "#fbfcfe";
    }

    let accentBorder = `1px solid ${cardBorder}`;
    if (hasError) accentBorder = "4px solid #d63638";
    else if (isChanged) accentBorder = "4px solid #dba617";

    return (
      <div
        key={field.key}
        ref={(el) => (fieldRefs.current[field.key] = el)}
        style={{
          gridColumn: compact ? "auto" : "1 / -1",
          boxSizing: "border-box",
          padding: "16px 18px",
          background: cardBg,
          border: `1px solid ${cardBorder}`,
          borderLeft: accentBorder,
          borderRadius: "8px",
          transition: "background 0.15s, border-color 0.15s",
        }}>
        {control}
        {hasError && (
          <p
            style={{
              color: "#d63638",
              fontSize: "12px",
              fontWeight: 600,
              marginTop: "8px",
              marginBottom: 0,
            }}>
            Ez a mező kitöltése kötelező.
          </p>
        )}
      </div>
    );
  };

  const visibleGroups = () =>
    schema && schema.length > 0
      ? schema.filter((group) => isGroupVisible(group, formData))
      : [];

  const validateForm = () => {
    if (!title || title.trim() === "") {
      return {
        message: "A Képzés Címe (Szak megnevezése) kötelező!",
        groupId: null,
        fieldKey: "__title__",
      };
    }
    if (!formData["kepzesi_forma"]) {
      return {
        message: "A Képzési Forma kiválasztása kötelező!",
        groupId: "alap_adatok",
        fieldKey: "kepzesi_forma",
      };
    }

    for (const group of visibleGroups()) {
      if (!group.fields) continue;
      for (const field of group.fields) {
        if (!field.is_required || field.is_readonly || effectiveReadonly)
          continue;
        const val = formData[field.key];
        if (isFieldEmpty(field, val)) {
          return {
            message: `Kérlek töltsd ki a következő kötelező mezőt a(z) "${group.group_label}" fülön: ${field.label}`,
            groupId: group.group_id,
            fieldKey: field.key,
          };
        }
      }
    }
    return null;
  };

  const handleSave = () => {
    if (!canSave) return;
    const error = validateForm();
    if (error) {
      setMessage({ type: "error", text: error.message });
      setErrorField(error.fieldKey);
      if (error.fieldKey === "__title__") {
        window.scrollTo({ top: 0, behavior: "smooth" });
      } else if (error.groupId) {
        setJumpToTab(error.groupId);
        setTabForceKey((k) => k + 1);
      }
      return;
    }

    setErrorField(null);
    setIsSaving(true);
    setMessage(null);

    const processedData = { ...formData };
    for (const [key, val] of Object.entries(processedData)) {
      if (Array.isArray(val)) {
        if (val.length > 0 && typeof val[0] === "object") {
          processedData[key] = val;
        } else {
          processedData[key] = val.join("; ");
        }
      }
    }

    // A sikertelen mentést korábban a nyers WP-üzenet jelezte ("A süti ellenőrzés
    // sikertelen"), amiből nem derült ki, hogy NEM mentett - ezért mondjuk ki, és
    // azt is, hogy mit tegyen (főleg: NE töltse újra az oldalt, mert elveszne minden).
    const SESSION_EXPIRED_TEXT =
      "A mentés NEM történt meg, mert lejárt a bejelentkezésed. A módosításaid ezen a lapon megvannak - NE töltsd újra és ne zárd be az oldalt! Jelentkezz be újra (a felugró ablakban vagy egy új lapon), majd nyomd meg ismét az „Adatlap Mentése” gombot.";
    const failSave = (text) => {
      setSaveFailedAt(new Date());
      setMessage({ type: "error", text });
      setIsSaving(false);
      window.scrollTo({ top: 0, behavior: "smooth" });
    };

    restFetch(restUrl, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        local_post_id: postId,
        title: title,
        course_data: processedData,
      }),
    })
      // Nem JSON válasz (pl. a bejelentkező oldal HTML-je) is hibának számít, nem
      // "hálózati hibának" - a szerver elérhető volt, csak nem mentett.
      .then((res) =>
        res.json().catch(() => ({ success: false, code: "invalid_response" })),
      )
      .then((data) => {
        if (data.success) {
          setMessage({ type: "success", text: data.message });
          savedSnapshot.current = { title, formData };
          setLastSavedAt(new Date());
          setSaveFailedAt(null);
          fetchVersions();
          setIsSaving(false);
          window.scrollTo({ top: 0, behavior: "smooth" });
        } else if (
          data.code === "rest_cookie_invalid_nonce" ||
          data.code === "rest_not_logged_in" ||
          data.code === "invalid_response"
        ) {
          failSave(SESSION_EXPIRED_TEXT);
        } else if (data.local_post_id) {
          // "Helyben mentve, DE a Hub hibát jelzett": helyben MENTETT, ezért nem
          // jelöljük sikertelennek - a korábbi viselkedés marad (hibaüzenet, a Hub-
          // szinkron miatt a "nem mentett" állapot is megmarad, újra lehet próbálni).
          setMessage({ type: "error", text: data.message });
          setIsSaving(false);
          window.scrollTo({ top: 0, behavior: "smooth" });
        } else {
          failSave(
            `A mentés NEM történt meg: ${data.message || data.code || "ismeretlen hiba"}`,
          );
        }
      })
      .catch((err) => {
        failSave(
          err && err.sessionExpired
            ? SESSION_EXPIRED_TEXT
            : "A mentés NEM történt meg: nem sikerült elérni a szervert. A módosításaid ezen a lapon megvannak - ellenőrizd a kapcsolatot, majd próbáld újra a mentést.",
        );
      });
  };

  const buildTabs = () => {
    if (!schema || schema.length === 0) return [];

    return visibleGroups().map((group) => {
      const required = getGroupCompletion(group);
      let badge = null;
      if (required && !effectiveReadonly) {
        const filled = required.filter(
          (f) => !isFieldEmpty(f, formData[f.key]),
        ).length;
        const complete = filled === required.length;
        badge = (
          <span
            style={{
              marginLeft: "6px",
              display: "inline-block",
              minWidth: "16px",
              padding: "0 5px",
              borderRadius: "9px",
              fontSize: "10px",
              lineHeight: "16px",
              fontWeight: 700,
              textAlign: "center",
              color: complete ? "#1a7f37" : "#996800",
              background: complete ? "#edfaef" : "#fff8e5",
              border: `1px solid ${complete ? "#b4e3bc" : "#f0dca0"}`,
            }}>
            {complete ? "✓" : `${filled}/${required.length}`}
          </span>
        );
      }

      return {
        name: group.group_id,
        title: (
          <span>
            {group.group_label}
            {badge}
          </span>
        ),
        className: "szeducate-tab-" + group.group_id,
        fields: group.fields,
      };
    });
  };

  const tabs = buildTabs();
  const overallRequired = visibleGroups().flatMap(
    (g) => getGroupCompletion(g) || [],
  );
  const overallFilled = overallRequired.filter(
    (f) => !isFieldEmpty(f, formData[f.key]),
  ).length;

  // key -> label az összes séma-mezőhöz (fülektől függetlenül), a verzió-előzmények
  // és a "módosítva az utolsó mentés óta" lista feliratozásához.
  const allSchemaFields = (schema || []).flatMap((g) => g.fields || []);
  const fieldLabelByKey = allSchemaFields.reduce((acc, f) => {
    acc[f.key] = f.label;
    return acc;
  }, {});

  // Ugyanaz a mező-kulcs több fülön/csoportban is szerepelhet a sémában (pl. a
  // képzési forma szerint feltételesen megjelenő fülek gyakran ugyanazokat a
  // kulcsokat használják újra) - kulcs szerint egyedivé tesszük, hogy egy módosított
  // mező csak EGYSZER jelenjen meg a listában, ne annyiszor, ahány fülön előfordul.
  const changedFieldKeys = Array.from(
    new Set(
      allSchemaFields
        .filter((f) => isFieldChangedSinceSave(f.key))
        .map((f) => f.key),
    ),
  );

  const changedSinceSave = [
    ...(title !== savedSnapshot.current.title ? ["Cím"] : []),
    ...changedFieldKeys.map((key) => fieldLabelByKey[key] || key),
  ];

  const describeChangedFields = (keys) =>
    (keys || []).map((key) => {
      if (key === "__initial__") return "Kezdeti verzió";
      if (key === "__title__") return "Cím";
      if (key === "__hub_rejected__") return "⚠ Hubra nem került fel";
      return fieldLabelByKey[key] || key;
    });

  return (
    <div
      className="szeducate-react-wrapper"
      style={{ maxWidth: "1200px", margin: "0 auto" }}>
      {message && (
        <Notice
          status={message.type}
          isDismissible={true}
          onRemove={() => setMessage(null)}
          style={{ marginBottom: "20px" }}>
          {message.text}
        </Notice>
      )}

      {globalReadonly && (
        <Notice
          status="warning"
          isDismissible={false}
          style={{ marginBottom: "20px" }}>
          <strong>Figyelem:</strong> Nincs jogosultságod a képzés adatainak
          módosítására. Az űrlap csak olvasható módban nyílt meg.
        </Notice>
      )}

      {!globalReadonly && isLockedByOther && (
        <Notice
          status="warning"
          isDismissible={false}
          style={{ marginBottom: "20px" }}>
          <strong>Figyelem:</strong> Ezt a Képzést jelenleg{" "}
          <strong>{lockInfo.lockedByUser}</strong> szerkeszti a(z){" "}
          <strong>{lockInfo.lockedByClient}</strong> oldalon. Amíg ott nyitva
          van a szerkesztő, itt csak megtekintheted az adatokat - így
          elkerülhető, hogy két hely egymás mentését írja felül.
        </Notice>
      )}

      <div
        style={{
          display: "flex",
          gap: "20px",
          alignItems: "flex-start",
          flexWrap: "wrap",
          position: "relative",
        }}>
        {/* Bal oldali statikus kártya */}
        <div style={{ flex: "3 1 620px", minWidth: 0 }}>
          <div
            style={{
              background: "#fff",
              border: "1px solid #c3c4c7",
              borderRadius: "6px",
              boxShadow: "0 1px 2px rgba(0,0,0,.05)",
            }}>
            <h2
              style={{
                padding: "15px 20px",
                margin: 0,
                borderBottom: "1px solid #c3c4c7",
                fontSize: "14px",
                fontWeight: 600,
                background: "#f6f7f7",
                borderRadius: "6px 6px 0 0",
                display: "flex",
                alignItems: "center",
                justifyContent: "space-between",
                flexWrap: "wrap",
                gap: "8px",
              }}>
              <span>
                Képzés Részletei {effectiveReadonly ? "(Csak Megtekintés)" : ""}
              </span>
              {!effectiveReadonly && overallRequired.length > 0 && (
                <span
                  style={{
                    fontSize: "12px",
                    fontWeight: 500,
                    color:
                      overallFilled === overallRequired.length
                        ? "#1a7f37"
                        : "#996800",
                  }}>
                  Kötelező mezők: {overallFilled}/{overallRequired.length}{" "}
                  kitöltve
                </span>
              )}
            </h2>
            <div style={{ padding: "20px" }}>
              {schema && schema.length > 0 ? (
                <TabPanel
                  key={tabForceKey}
                  className="szeducate-tabs"
                  activeClass="is-active"
                  initialTabName={jumpToTab || undefined}
                  tabs={tabs}>
                  {(tab) => (
                    <div
                      style={{
                        padding: "20px 0",
                        display: "grid",
                        // Legfeljebb 2 oszlop - de ha a hely szűkös (pl. keskenyebb ablak),
                        // magától 1 oszlopra esik vissza ahelyett, hogy összenyomná a mezőket.
                        gridTemplateColumns:
                          "repeat(auto-fit, minmax(max(240px, calc((100% - 16px) / 2)), 1fr))",
                        alignItems: "start",
                        gap: "16px",
                      }}>
                      {tab.fields &&
                        tab.fields.map((field) => renderField(field))}
                    </div>
                  )}
                </TabPanel>
              ) : (
                <Notice
                  status="warning"
                  isDismissible={false}
                  style={{ marginTop: "20px" }}>
                  Hiányzó séma! Kérlek szinkronizálj a Hubbal a Beállításokban.
                </Notice>
              )}
            </div>
          </div>
        </div>

        {/* Jobb oldali ragadós (sticky) kártya */}
        <div
          style={{
            flex: "1 1 280px",
            position: "sticky",
            top: "50px",
            zIndex: 10,
          }}>
          <div
            style={{
              background: "#fff",
              border: "1px solid #c3c4c7",
              borderRadius: "6px",
              boxShadow: "0 1px 2px rgba(0,0,0,.05)",
            }}>
            <h2
              style={{
                padding: "15px 20px",
                margin: 0,
                borderBottom: "1px solid #c3c4c7",
                fontSize: "14px",
                fontWeight: 600,
                background: "#f6f7f7",
                borderRadius: "6px 6px 0 0",
              }}>
              Mentés és Megnevezés
            </h2>
            <div style={{ padding: "20px" }}>
              <TextControl
                label={
                  <span
                    style={{
                      fontWeight: 600,
                      fontSize: "13px",
                      color: "#1d2327",
                      display: "inline-flex",
                      alignItems: "center",
                    }}>
                    Képzés Címe (Szak megnevezése){" "}
                    <span style={{ color: "#d63638", marginLeft: "4px" }}>
                      *
                    </span>{" "}
                    {title !== savedSnapshot.current.title && (
                      <>
                        <span
                          style={{
                            color: "#8a6100",
                            fontSize: "10px",
                            fontWeight: 700,
                            textTransform: "uppercase",
                            letterSpacing: "0.04em",
                            marginLeft: "4px",
                            padding: "2px 7px",
                            borderRadius: "10px",
                            background: "#fff2c9",
                            border: "1px solid #f0dca0",
                            verticalAlign: "middle",
                          }}>
                          Módosítva
                        </span>
                        <ResetButton
                          onClick={() => {
                            setTitle(savedSnapshot.current.title);
                            if (errorField === "__title__") setErrorField(null);
                          }}
                        />
                      </>
                    )}
                  </span>
                }
                value={title}
                onChange={(value) => {
                  if (errorField === "__title__") setErrorField(null);
                  setTitle(value);
                }}
                help="Ez jelenik meg a listákban és a címekben."
                disabled={effectiveReadonly}
                style={{
                  marginBottom: "20px",
                  outline:
                    errorField === "__title__" ? "2px solid #d63638" : "none",
                  borderRadius: errorField === "__title__" ? "4px" : undefined,
                }}
              />

              {!effectiveReadonly && (
                <>
                  <Button
                    isPrimary
                    isLarge
                    style={{
                      width: "100%",
                      justifyContent: "center",
                      marginTop: "10px",
                    }}
                    onClick={handleSave}
                    disabled={isSaving}>
                    {isSaving ? <Spinner /> : "Adatlap Mentése"}
                  </Button>

                  <div
                    style={{
                      marginTop: "12px",
                      textAlign: "center",
                      fontSize: "12px",
                    }}>
                    {saveFailedAt && isDirty ? (
                      <span style={{ color: "#b32d2e", fontWeight: 600 }}>
                        &#10007; Mentés sikertelen{" "}
                        {saveFailedAt.toLocaleTimeString("hu-HU", {
                          hour: "2-digit",
                          minute: "2-digit",
                        })}
                        -kor - a módosítások NINCSENEK elmentve
                      </span>
                    ) : isDirty ? (
                      <span style={{ color: "#996800", fontWeight: 600 }}>
                        &#9679; Nem mentett módosítások
                      </span>
                    ) : lastSavedAt ? (
                      <span style={{ color: "#1a7f37" }}>
                        &#10003; Mentve{" "}
                        {lastSavedAt.toLocaleTimeString("hu-HU", {
                          hour: "2-digit",
                          minute: "2-digit",
                        })}
                        -kor
                      </span>
                    ) : (
                      <span style={{ color: "#8c8f94" }}>
                        Nincs még mentett módosítás ebben a munkamenetben.
                      </span>
                    )}
                  </div>
                </>
              )}

              <p
                style={{
                  fontSize: "12px",
                  color: "#666",
                  marginTop: "15px",
                  marginBottom: 0,
                  textAlign: "center",
                }}>
                {globalReadonly
                  ? "Nincs jogosultságod módosítani ezt a képzést."
                  : isLockedByOther
                  ? "Amíg más szerkeszti máshol, itt nem menthetsz."
                  : "A csillaggal (*) jelölt mezők kitöltése kötelező."}
              </p>
            </div>
          </div>

          <div
            style={{
              background: "#fff",
              border: "1px solid #c3c4c7",
              borderRadius: "6px",
              boxShadow: "0 1px 2px rgba(0,0,0,.05)",
              marginTop: "16px",
            }}>
            <h2
              style={{
                padding: "15px 20px",
                margin: 0,
                borderBottom: "1px solid #c3c4c7",
                fontSize: "14px",
                fontWeight: 600,
                background: "#f6f7f7",
                borderRadius: "6px 6px 0 0",
              }}>
              Verzió Előzmények
            </h2>
            <div style={{ padding: "20px" }}>
              <div style={{ marginBottom: "20px" }}>
                <div
                  style={{
                    fontSize: "11px",
                    fontWeight: 700,
                    color: "#50575e",
                    textTransform: "uppercase",
                    letterSpacing: "0.03em",
                    marginBottom: "8px",
                  }}>
                  Módosítva az utolsó mentés óta
                </div>
                {changedSinceSave.length === 0 ? (
                  <p style={{ fontSize: "12px", color: "#8c8f94", margin: 0 }}>
                    Nincs mentetlen módosítás.
                  </p>
                ) : (
                  <div
                    style={{ display: "flex", flexWrap: "wrap", gap: "6px" }}>
                    {changedSinceSave.map((label, i) => (
                      <span
                        key={i}
                        style={{
                          fontSize: "11px",
                          fontWeight: 600,
                          color: "#8a6100",
                          background: "#fff2c9",
                          border: "1px solid #f0dca0",
                          borderRadius: "10px",
                          padding: "3px 9px",
                        }}>
                        {label}
                      </span>
                    ))}
                  </div>
                )}
              </div>

              <div>
                <div
                  style={{
                    display: "flex",
                    justifyContent: "space-between",
                    alignItems: "center",
                    marginBottom: "8px",
                  }}>
                  <span
                    style={{
                      fontSize: "11px",
                      fontWeight: 700,
                      color: "#50575e",
                      textTransform: "uppercase",
                      letterSpacing: "0.03em",
                    }}>
                    Korábbi verziók
                  </span>
                  {postId ? (
                    <button
                      type="button"
                      onClick={fetchVersions}
                      style={{
                        background: "none",
                        border: "none",
                        color: "#2271b1",
                        fontSize: "11px",
                        cursor: "pointer",
                        padding: 0,
                      }}>
                      Frissítés
                    </button>
                  ) : null}
                </div>

                {postId && !isLoadingVersions && versionsSource === "local" && (
                  <p
                    style={{
                      fontSize: "11px",
                      color: "#996800",
                      background: "#fff8e5",
                      border: "1px solid #f0dca0",
                      borderRadius: "4px",
                      padding: "6px 8px",
                      margin: "0 0 8px 0",
                    }}>
                    {versionsHubStatus === "forbidden"
                      ? "A Hub elutasította a hozzáférést ehhez a képzéshez (a Hubon tárolt állapota nem tartozik a kliens jogosultsági körébe), ezért csak az ezen a kliensen mentett előzmény látszik. A „Hubra nem került fel” jelölésű mentések nem jutottak el a Hubra."
                      : versionsHubStatus === "not_synced"
                        ? "Ez a képzés még nem került fel a Hubra - csak az ezen a kliensen mentett előzmény látszik."
                        : "A Hub jelenleg nem érhető el - csak az ezen a kliensen ismert (nem feltétlenül teljes) előzmény látszik."}
                  </p>
                )}

                {!postId ? (
                  <p style={{ fontSize: "12px", color: "#8c8f94", margin: 0 }}>
                    Az előzmények az első mentés után lesznek elérhetők.
                  </p>
                ) : isLoadingVersions ? (
                  <Spinner />
                ) : versions.length === 0 ? (
                  <p style={{ fontSize: "12px", color: "#8c8f94", margin: 0 }}>
                    Még nincs rögzített verzió.
                  </p>
                ) : (
                  <div
                    style={{
                      display: "flex",
                      flexDirection: "column",
                      gap: "8px",
                      maxHeight: "380px",
                      overflowY: "auto",
                    }}>
                    {versions.map((v, index) => {
                      const isCurrent = index === 0;
                      const labels = describeChangedFields(v.changed_fields);
                      return (
                        <div
                          key={v.id}
                          style={{
                            border: "1px solid #e2e4e7",
                            borderRadius: "6px",
                            padding: "10px 12px",
                            background: isCurrent ? "#f6fbf7" : "#fff",
                          }}>
                          <div
                            style={{
                              display: "flex",
                              justifyContent: "space-between",
                              alignItems: "baseline",
                              gap: "8px",
                            }}>
                            <strong style={{ fontSize: "12px" }}>
                              {new Date(
                                v.edited_at.replace(" ", "T"),
                              ).toLocaleString("hu-HU")}
                            </strong>
                            {isCurrent && (
                              <span
                                style={{
                                  fontSize: "10px",
                                  fontWeight: 700,
                                  color: "#1a7f37",
                                  whiteSpace: "nowrap",
                                }}>
                                JELENLEGI
                              </span>
                            )}
                          </div>
                          <div
                            style={{
                              fontSize: "11px",
                              color: "#646970",
                              marginTop: "2px",
                            }}>
                            {v.edited_by}
                          </div>
                          {labels.length > 0 && (
                            <div
                              style={{
                                marginTop: "8px",
                                display: "flex",
                                flexWrap: "wrap",
                                gap: "4px",
                              }}>
                              {labels.slice(0, 6).map((l, i) => (
                                <span
                                  key={i}
                                  style={{
                                    fontSize: "10px",
                                    background: "#f0f0f1",
                                    border: "1px solid #dcdcde",
                                    borderRadius: "8px",
                                    padding: "1px 6px",
                                    color: "#50575e",
                                  }}>
                                  {l}
                                </span>
                              ))}
                              {labels.length > 6 && (
                                <span
                                  style={{
                                    fontSize: "10px",
                                    color: "#8c8f94",
                                  }}>
                                  +{labels.length - 6} további
                                </span>
                              )}
                            </div>
                          )}
                          {!isCurrent && !effectiveReadonly && (
                            <Button
                              isSecondary
                              isSmall
                              style={{ marginTop: "10px" }}
                              onClick={() => handleRestoreVersion(v)}
                              disabled={isRestoring === v.id}>
                              {isRestoring === v.id ? (
                                <Spinner />
                              ) : (
                                "Visszaállítás"
                              )}
                            </Button>
                          )}
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};

document.addEventListener("DOMContentLoaded", () => {
  const rootElement = document.getElementById("szeducate-react-root");
  if (rootElement) {
    render(<SZEducateEditor />, rootElement);
  }
});
