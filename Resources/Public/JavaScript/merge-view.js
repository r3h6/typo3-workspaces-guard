/**
 * Field view of the resolve dialog. The result column follows the decision
 * of the field: the workspace or live column for "keep workspace" and "take
 * live", the merge result for "use merge result" and while undecided, the
 * escaped manual value, or "not decided" for a field without merge.
 *
 * A merged field joins its merged chunks and decided conflict chunks into
 * the merge result (list items with ","), writes it into the field's merge
 * result value and fills the decided chunks into the result column, marked as the
 * chosen side; an edited chunk is unmarked. "Use merge result" stays
 * disabled until every conflict chunk is decided. Fields with a merge view
 * start in the preview and switch to it.
 */

import DocumentService from '@typo3/core/document-service.js';

/**
 * Keeps the elements and attributes of the core sanitizer's default preset
 * that formatted text needs, so a result joined in the browser renders as
 * safely as the one sanitized on the server.
 */
const ALLOWED_TAGS = new Set([
  'a', 'abbr', 'acronym', 'address', 'article', 'aside', 'b', 'bdi', 'bdo', 'big', 'blockquote', 'br',
  'caption', 'center', 'cite', 'code', 'col', 'colgroup', 'dd', 'del', 'dfn', 'div', 'dl', 'dt', 'em',
  'figcaption', 'figure', 'font', 'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'i', 'img',
  'ins', 'kbd', 'li', 'main', 'mark', 'nav', 'nobr', 'ol', 'p', 'pre', 'q', 's', 'samp', 'section',
  'small', 'span', 'strike', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead',
  'time', 'tr', 'tt', 'u', 'ul', 'var', 'wbr',
]);
const GLOBAL_ATTRIBUTES = ['class', 'id', 'dir', 'lang', 'role', 'title'];
const TAG_ATTRIBUTES = {
  a: ['href', 'name', 'rel', 'target'],
  img: ['alt', 'height', 'src', 'width'],
  li: ['value'],
  ol: ['reversed', 'start', 'type'],
  td: ['colspan', 'rowspan', 'scope'],
  th: ['colspan', 'rowspan', 'scope'],
};
const URL_SCHEMES = {
  href: ['http', 'https', 'mailto', 'tel'],
  src: ['http', 'https'],
};

/**
 * Removes every element and attribute not allowed; a removed element keeps
 * its content as the server's sanitizer does.
 */
function sanitize(html) {
  const body = new DOMParser().parseFromString(html, 'text/html').body;
  body.querySelectorAll('*').forEach((element) => {
    const tag = element.localName;
    if (!ALLOWED_TAGS.has(tag)) {
      element.replaceWith(...element.childNodes);
      return;
    }
    const allowed = [...GLOBAL_ATTRIBUTES, ...(TAG_ATTRIBUTES[tag] ?? [])];
    [...element.attributes].forEach(({ name, value }) => {
      if (!allowed.includes(name) && !name.startsWith('aria-') && !name.startsWith('data-')) {
        element.removeAttribute(name);
      } else if (URL_SCHEMES[name] && !isAllowedUrl(value, URL_SCHEMES[name])) {
        element.removeAttribute(name);
      }
    });
  });
  return body.innerHTML;
}

/**
 * A relative URL or one with an allowed scheme; browsers ignore control
 * characters and whitespace in a scheme, so they are dropped first.
 */
function isAllowedUrl(url, schemes) {
  const scheme = url.replace(/[\u0000-\u0020]/g, '').match(/^([^/?#]*?):/)?.[1].toLowerCase();
  return scheme === undefined || schemes.includes(scheme);
}

function escapeHtml(text) {
  const element = document.createElement('span');
  element.textContent = text;
  return element.innerHTML;
}

function parseJson(value) {
  return value ? JSON.parse(value) : null;
}

class FieldView {
  constructor(section) {
    this.section = section;
    this.field = section.dataset.workspacesguardField;
    this.richText = section.dataset.kind === 'richText';
    this.chunks = parseJson(section.dataset.chunks);
    this.previewChunks = parseJson(section.dataset.previewChunks) ?? [];
    this.separator = section.dataset.separator ?? '';
    this.htmlSeparator = section.dataset.htmlSeparator ?? '';
    this.choice = section.querySelector('[data-merge-result-choice]');
    this.output = section.querySelector('[data-merge-output]');
    this.manual = section.querySelector(`textarea[name="manual[${CSS.escape(this.field)}]"]`);
    this.preview = section.querySelector('[data-merge-preview]');
    this.result = this.preview.querySelector('[data-preview="result"]');
    this.workspace = this.preview.querySelector('[data-preview="workspace"]');
    this.live = this.preview.querySelector('[data-preview="live"]');
    if (this.richText && this.result.localName === 'iframe') {
      this.frames = true;
      const body = this.result.srcdoc.indexOf('<body>') + '<body>'.length;
      this.serverResult = this.result.srcdoc;
      this.documentStart = this.result.srcdoc.slice(0, body);
      this.documentEnd = '</body></html>';
    } else {
      this.serverResult = this.result.innerHTML;
    }
    if (section.querySelector('[data-merge-source]')) {
      section.querySelectorAll('[data-merge-mode]').forEach((button) => {
        button.addEventListener('click', () => this.showMode(button.dataset.mergeMode));
      });
      this.showMode('preview');
    }
    section.addEventListener('change', () => this.update());
    section.addEventListener('input', () => this.update());
    this.update();
  }

  update() {
    let texts = [];
    if (this.chunks) {
      texts = this.chunks.map((chunk, index) => chunk.result ?? this.conflictText(chunk, index));
      const decided = texts.every((text) => text !== null);
      if (this.choice) {
        this.choice.disabled = !decided;
        if (!decided) {
          this.choice.checked = false;
        }
      }
      if (this.output) {
        this.output.value = decided ? texts.filter((text) => text !== '').join(this.separator) : '';
      }
    }
    this.showResult(texts);
  }

  showMode(mode) {
    this.section.querySelector('[data-merge-source]').hidden = mode !== 'source';
    this.preview.hidden = mode === 'source';
    this.section.querySelectorAll('.btn-group [data-merge-mode]').forEach((button) => {
      button.classList.toggle('active', button.dataset.mergeMode === mode);
    });
  }

  showResult(texts) {
    const decision = this.section.querySelector(`input[name="decisions[${CSS.escape(this.field)}]"]:checked`)?.value ?? '';
    let html;
    if (decision === 'workspace') {
      html = this.columnHtml(this.workspace);
    } else if (decision === 'live') {
      html = this.columnHtml(this.live);
    } else if (decision === 'manual' && this.manual) {
      html = this.richText ? sanitize(this.manual.value) : escapeHtml(this.manual.value);
    } else if (this.chunks) {
      html = this.mergeHtml(texts);
    } else {
      html = null;
    }
    this.setResult(html);
  }

  columnHtml(column) {
    if (!this.frames) {
      return column.innerHTML;
    }
    return column.srcdoc.slice(this.documentStart.length, -this.documentEnd.length);
  }

  /**
   * The merge result with each decided conflict chunk filled in, marked as
   * its side; null while it is the server's result.
   */
  mergeHtml(texts) {
    let undecided = 0;
    const parts = this.previewChunks.map((chunk, index) => {
      if (!chunk.conflict) {
        return chunk.result;
      }
      const decision = this.chunkDecision(index);
      const decided = {
        workspace: chunk.workspace,
        live: chunk.live,
        both: [chunk.workspace, chunk.live].filter((part) => part).join(this.htmlSeparator),
        edit: this.richText ? texts[index] : escapeHtml(texts[index] ?? ''),
      }[decision] ?? null;
      if (decided === null) {
        undecided++;
        return chunk.result;
      }
      return decided;
    });
    const hint = this.section.querySelector('[data-undecided-hint]');
    if (hint) {
      hint.querySelector('[data-undecided-count]').textContent = String(undecided);
      hint.hidden = undecided === 0;
    }
    const conflicts = this.previewChunks.filter((chunk) => chunk.conflict).length;
    return undecided === conflicts ? null : parts.filter((part) => part).join(this.htmlSeparator);
  }

  /**
   * Shows the given HTML in the result column, the server's result for
   * null. Rich text is sanitized and rendered in its frame.
   */
  setResult(html) {
    if (this.frames) {
      const srcdoc = html === null ? this.serverResult : this.documentStart + sanitize(html) + this.documentEnd;
      if (this.result.srcdoc !== srcdoc) {
        this.result.srcdoc = srcdoc;
      }
      return;
    }
    const content = html === null ? this.serverResult : html;
    if (this.result.innerHTML !== content) {
      this.result.innerHTML = content;
    }
  }

  chunkDecision(index) {
    return this.section.querySelector(`[data-chunk="${index}"] input[type="radio"]:checked`)?.value;
  }

  conflictText(chunk, index) {
    const cell = this.section.querySelector(`[data-chunk="${index}"]`);
    if (!cell) {
      return null;
    }
    const decision = this.chunkDecision(index);
    const edit = cell.querySelector('[data-chunk-edit]');
    if (edit) {
      edit.hidden = decision !== 'edit';
    }
    const text = {
      workspace: chunk.workspace,
      live: chunk.live,
      both: [chunk.workspace, chunk.live].filter((part) => part !== '').join(this.separator),
      edit: edit?.value,
    }[decision] ?? null;
    const result = cell.querySelector('[data-chunk-result]');
    if (result) {
      result.textContent = text ?? '';
    }
    return text;
  }
}

// The module loads async in the head and can run before the fields exist.
DocumentService.ready().then(() => {
  document.querySelectorAll('[data-workspacesguard-field]').forEach((section) => new FieldView(section));
});
