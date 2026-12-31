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
import Composer, { clearDraft, drafts, headingKey } from "@moodle/lms/mod_hiveforum/common/Composer";
import Icon from "@moodle/lms/mod_hiveforum/common/Icon";
import { useStrings } from "@moodle/lms/mod_hiveforum/common/i18n";
import { unexpected } from "@moodle/lms/mod_hiveforum/common/notify";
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
  const titleErrorId = useId();
  const titleRef = useRef(null);
  const draftKey = `new/${cmid}`;
  const defaults = {
    name: "",
    isquestion: posttypes.length === 1 && posttypes[0] === "question",
    groupid: targets.some((g) => g.id === activegroup) ? activegroup : targets[0]?.id ?? 0,
    tags: []
  };
  const [saved] = useState(() => {
    try {
      const draft = { ...defaults, ...JSON.parse(drafts.get(headingKey(draftKey)) || "{}") };
      return {
        ...draft,
        isquestion: posttypes.length > 1 ? draft.isquestion : defaults.isquestion,
        groupid: targets.some((g) => g.id === draft.groupid) ? draft.groupid : defaults.groupid
      };
    } catch {
      return defaults;
    }
  });
  const [name, setName] = useState(saved.name);
  const [isquestion, setIsquestion] = useState(saved.isquestion);
  const [groupid, setGroupid] = useState(saved.groupid);
  const [tags, setTags] = useState(saved.tags);
  const [titleError, setTitleError] = useState(false);
  const typesRef = useRef(null);
  useEffect(() => titleRef.current?.focus(), []);
  const changed = name !== "" || tags.length > 0 || isquestion !== defaults.isquestion || groupid !== defaults.groupid;
  useEffect(() => {
    drafts.set(headingKey(draftKey), changed ? JSON.stringify({ name, isquestion, groupid, tags }) : "");
  }, [draftKey, changed, name, isquestion, groupid, tags]);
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
      clearDraft(draftKey);
      window.location.href = result.url;
    } catch (error) {
      unexpected(error);
      throw error;
    }
  }, "submit");
  return /* @__PURE__ */ jsxDEV("section", { className: "hf-newdiscussion", "aria-labelledby": `${titleId}-heading`, children: [
    /* @__PURE__ */ jsxDEV("div", { className: "hf-newdiscussion__head", children: [
      /* @__PURE__ */ jsxDEV("h2", { id: `${titleId}-heading`, className: "hf-newdiscussion__heading", children: [
        /* @__PURE__ */ jsxDEV(Icon, { name: "sparkles", size: 18 }, void 0, false, {
          fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
          lineNumber: 149,
          columnNumber: 21
        }, this),
        " ",
        t("newdiscussion")
      ] }, void 0, true, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 148,
        columnNumber: 17
      }, this),
      /* @__PURE__ */ jsxDEV("button", { type: "button", className: "hf-iconbtn", onClick: onClose, "aria-label": t("close"), children: /* @__PURE__ */ jsxDEV(Icon, { name: "x" }, void 0, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 152,
        columnNumber: 21
      }, this) }, void 0, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 151,
        columnNumber: 17
      }, this)
    ] }, void 0, true, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 147,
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
                  lineNumber: 161,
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
              lineNumber: 159,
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
                  lineNumber: 165,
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
              lineNumber: 163,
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
        lineNumber: 157,
        columnNumber: 13
      },
      this
    ),
    /* @__PURE__ */ jsxDEV("p", { className: "hf-newdiscussion__help", children: isquestion ? t("typequestion_help") : t("typediscussion_help") }, void 0, false, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 169,
      columnNumber: 13
    }, this),
    /* @__PURE__ */ jsxDEV("label", { htmlFor: titleId, className: "visually-hidden", children: t("discussiontitle") }, void 0, false, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 171,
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
        "aria-describedby": titleError ? titleErrorId : void 0,
        onChange: (e) => {
          setName(e.target.value);
          setTitleError(false);
        }
      },
      void 0,
      false,
      {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 172,
        columnNumber: 13
      },
      this
    ),
    titleError && /* @__PURE__ */ jsxDEV("p", { id: titleErrorId, className: "hf-field-error", children: t("errornameempty") }, void 0, false, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 186,
      columnNumber: 28
    }, this),
    targets.length > 0 && /* @__PURE__ */ jsxDEV("label", { className: "hf-target", children: [
      /* @__PURE__ */ jsxDEV(Icon, { name: "users2", size: 15 }, void 0, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 190,
        columnNumber: 21
      }, this),
      /* @__PURE__ */ jsxDEV("span", { children: t("postto") }, void 0, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 191,
        columnNumber: 21
      }, this),
      /* @__PURE__ */ jsxDEV("select", { value: groupid, onChange: (e) => setGroupid(Number(e.target.value)), disabled: targets.length === 1, children: targets.map((g) => /* @__PURE__ */ jsxDEV("option", { value: g.id, children: g.name }, g.id, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 193,
        columnNumber: 45
      }, this)) }, void 0, false, {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 192,
        columnNumber: 21
      }, this)
    ] }, void 0, true, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 189,
      columnNumber: 17
    }, this),
    allowtags && /* @__PURE__ */ jsxDEV(TagInput, { tags, onChange: setTags, suggestions }, void 0, false, {
      fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
      lineNumber: 198,
      columnNumber: 27
    }, this),
    /* @__PURE__ */ jsxDEV(
      Composer,
      {
        draftKey,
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
            lineNumber: 211,
            columnNumber: 25
          }, this),
          " ",
          t("fulleditor")
        ] }, void 0, true, {
          fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
          lineNumber: 210,
          columnNumber: 21
        }, this)
      },
      void 0,
      false,
      {
        fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
        lineNumber: 200,
        columnNumber: 13
      },
      this
    )
  ] }, void 0, true, {
    fileName: "public/mod/hiveforum/js/esm/src/forum/NewDiscussion.tsx",
    lineNumber: 146,
    columnNumber: 9
  }, this);
}
__name(NewDiscussion, "NewDiscussion");
export {
  NewDiscussion as default
};
//# sourceMappingURL=NewDiscussion.dev.js.map
