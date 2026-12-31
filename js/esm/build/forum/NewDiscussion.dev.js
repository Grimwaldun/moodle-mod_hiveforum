var __defProp = Object.defineProperty;
var __name = (target, value) => __defProp(target, "name", { value, configurable: true });
import { jsxDEV } from "react/jsx-dev-runtime";
/**
 * Inline "new discussion" panel.
 *
 * @module     mod_hiveforum/forum/NewDiscussion
 * @author     Grimwaldun <crymson.dev@gmail.com>
 * @copyright  2026 Hiveforum contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import { useEffect, useId, useRef, useState } from "react";
import config from "@moodle/lms/core/config";
import Composer from "@moodle/lms/mod_hiveforum/common/Composer";
import Icon from "@moodle/lms/mod_hiveforum/common/Icon";
import { useStrings } from "@moodle/lms/mod_hiveforum/common/i18n";
import { exception } from "@moodle/lms/mod_hiveforum/common/notify";
import { createDiscussion } from "@moodle/lms/mod_hiveforum/common/repository";
import TagInput from "@moodle/lms/mod_hiveforum/common/TagInput";
function NewDiscussion({
  cmid,
  allowtags,
  suggestions,
  fulleditorurl,
  user,
  posttypes,
  targets,
  activegroup,
  onClose
}) {
  const t = useStrings();
  const titleId = useId();
  const titleRef = useRef(null);
  const [name, setName] = useState("");
  const [isquestion, setIsquestion] = useState(posttypes.length === 1 && posttypes[0] === "question");
  const [groupid, setGroupid] = useState(() => targets.some((g) => g.id === activegroup) ? activegroup : targets[0]?.id ?? 0);
  const [tags, setTags] = useState([]);
  const [titleError, setTitleError] = useState(false);
  const typesRef = useRef(null);
  useEffect(() => titleRef.current?.focus(), []);
  const onTypeKeyDown = /* @__PURE__ */ __name((e) => {
    if (!["ArrowLeft", "ArrowRight", "ArrowUp", "ArrowDown"].includes(e.key)) {
      return;
    }
    e.preventDefault();
    const question = !isquestion;
    setIsquestion(question);
    typesRef.current?.querySelectorAll('[role="radio"]')[question ? 1 : 0]?.focus();
  }, "onTypeKeyDown");
  const openFullEditor = /* @__PURE__ */ __name((e, message) => {
    const typed = message.trim() || name.trim() || tags.length > 0 || isquestion && posttypes.length > 1;
    if (!typed || e.ctrlKey || e.metaKey || e.shiftKey) {
      return;
    }
    e.preventDefault();
    const form = document.createElement("form");
    form.method = "post";
    form.action = fulleditorurl;
    const fields = {
      sesskey: config.sesskey,
      prefill: "1",
      prefillname: name,
      prefillmessage: message,
      prefilltags: tags.join(","),
      prefillquestion: isquestion ? "1" : "0",
      prefillgroup: String(groupid)
    };
    for (const [key, value] of Object.entries(fields)) {
      const field = document.createElement("textarea");
      field.name = key;
      field.value = value;
      form.append(field);
    }
    form.hidden = true;
    document.body.append(form);
    form.submit();
  }, "openFullEditor");
  const submit = /* @__PURE__ */ __name(async (message) => {
    if (!name.trim()) {
      setTitleError(true);
      titleRef.current?.focus();
      throw new Error("Title required");
    }
    try {
      const result = await createDiscussion({ cmid, name: name.trim(), message, isquestion, tags, groupid });
      window.location.href = result.url;
    } catch (error) {
      exception(error);
      throw error;
    }
  }, "submit");
  return /* @__PURE__ */ jsxDEV("section", { className: "hf-newdiscussion", "aria-labelledby": `${titleId}-heading`, children: [
    /* @__PURE__ */ jsxDEV("div", { className: "hf-newdiscussion__head", children: [
      /* @__PURE__ */ jsxDEV("h2", { id: `${titleId}-heading`, className: "hf-newdiscussion__heading", children: [
        /* @__PURE__ */ jsxDEV(Icon, { name: "sparkles", size: 18 }, void 0, false, {
          fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
          lineNumber: 123,
          columnNumber: 21
        }, this),
        " ",
        t("newdiscussion")
      ] }, void 0, true, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 122,
        columnNumber: 17
      }, this),
      /* @__PURE__ */ jsxDEV("button", { type: "button", className: "hf-iconbtn", onClick: onClose, "aria-label": t("close"), children: /* @__PURE__ */ jsxDEV(Icon, { name: "x" }, void 0, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 126,
        columnNumber: 21
      }, this) }, void 0, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 125,
        columnNumber: 17
      }, this)
    ] }, void 0, true, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 121,
      columnNumber: 13
    }, this),
    posttypes.length > 1 && /* @__PURE__ */ jsxDEV(
      "div",
      {
        className: "hf-segmented",
        role: "radiogroup",
        "aria-label": t("discussiontype"),
        ref: typesRef,
        onKeyDown: onTypeKeyDown,
        children: [
          /* @__PURE__ */ jsxDEV(
            "button",
            {
              type: "button",
              role: "radio",
              "aria-checked": !isquestion,
              tabIndex: isquestion ? -1 : 0,
              className: !isquestion ? "is-active" : "",
              onClick: () => setIsquestion(false),
              children: [
                /* @__PURE__ */ jsxDEV(Icon, { name: "chat", size: 16 }, void 0, false, {
                  fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
                  lineNumber: 135,
                  columnNumber: 21
                }, this),
                " ",
                t("typediscussion")
              ]
            },
            void 0,
            true,
            {
              fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
              lineNumber: 133,
              columnNumber: 17
            },
            this
          ),
          /* @__PURE__ */ jsxDEV(
            "button",
            {
              type: "button",
              role: "radio",
              "aria-checked": isquestion,
              tabIndex: isquestion ? 0 : -1,
              className: isquestion ? "is-active" : "",
              onClick: () => setIsquestion(true),
              children: [
                /* @__PURE__ */ jsxDEV(Icon, { name: "question", size: 16 }, void 0, false, {
                  fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
                  lineNumber: 139,
                  columnNumber: 21
                }, this),
                " ",
                t("typequestion")
              ]
            },
            void 0,
            true,
            {
              fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
              lineNumber: 137,
              columnNumber: 17
            },
            this
          )
        ]
      },
      void 0,
      true,
      {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 131,
        columnNumber: 13
      },
      this
    ),
    /* @__PURE__ */ jsxDEV("p", { className: "hf-newdiscussion__help", children: isquestion ? t("typequestion_help") : t("typediscussion_help") }, void 0, false, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 143,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("label", { htmlFor: titleId, className: "visually-hidden", children: t("discussiontitle") }, void 0, false, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 145,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV(
      "input",
      {
        id: titleId,
        ref: titleRef,
        className: `hf-newdiscussion__title ${titleError ? "is-invalid" : ""}`,
        value: name,
        maxLength: 255,
        placeholder: isquestion ? t("questiontitleplaceholder") : t("discussiontitleplaceholder"),
        "aria-invalid": titleError,
        onChange: (e) => {
          setName(e.target.value);
          setTitleError(false);
        }
      },
      void 0,
      false,
      {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 146,
        columnNumber: 13
      },
      this
    ),
    titleError && /* @__PURE__ */ jsxDEV("p", { className: "hf-field-error", children: t("errornameempty") }, void 0, false, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 159,
      columnNumber: 28
    }, this),
    targets.length > 0 && /* @__PURE__ */ jsxDEV("label", { className: "hf-target", children: [
      /* @__PURE__ */ jsxDEV(Icon, { name: "users2", size: 15 }, void 0, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 163,
        columnNumber: 21
      }, this),
      /* @__PURE__ */ jsxDEV("span", { children: t("postto") }, void 0, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 164,
        columnNumber: 21
      }, this),
      /* @__PURE__ */ jsxDEV("select", { value: groupid, onChange: (e) => setGroupid(Number(e.target.value)), disabled: targets.length === 1, children: targets.map((g) => /* @__PURE__ */ jsxDEV("option", { value: g.id, children: g.name }, g.id, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 166,
        columnNumber: 45
      }, this)) }, void 0, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 165,
        columnNumber: 21
      }, this)
    ] }, void 0, true, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 162,
      columnNumber: 17
    }, this),
    allowtags && /* @__PURE__ */ jsxDEV(TagInput, { tags, onChange: setTags, suggestions }, void 0, false, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 171,
      columnNumber: 27
    }, this),
    /* @__PURE__ */ jsxDEV(
      Composer,
      {
        draftKey: `new/${cmid}`,
        label: t("message"),
        placeholder: t("messageplaceholder"),
        submitLabel: t("publishdiscussion"),
        onSubmit: submit,
        onCancel: onClose,
        user,
        mentions: { cmid, discussionid: 0 },
        extra: (getMessage) => /* @__PURE__ */ jsxDEV("a", { className: "hf-fulleditor", href: fulleditorurl, onClick: (e) => openFullEditor(e, getMessage()), children: [
          /* @__PURE__ */ jsxDEV(Icon, { name: "expand", size: 14 }, void 0, false, {
            fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
            lineNumber: 184,
            columnNumber: 25
          }, this),
          " ",
          t("fulleditor")
        ] }, void 0, true, {
          fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
          lineNumber: 183,
          columnNumber: 21
        }, this)
      },
      void 0,
      false,
      {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 173,
        columnNumber: 13
      },
      this
    )
  ] }, void 0, true, {
    fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
    lineNumber: 120,
    columnNumber: 9
  }, this);
}
__name(NewDiscussion, "NewDiscussion");
export {
  NewDiscussion as default
};
//# sourceMappingURL=NewDiscussion.dev.js.map
