/**
 * Merge view of the resolve dialog: joins the merged chunks and the
 * decided conflict chunks of a text field into its merge result, shows it
 * per conflict chunk and writes it into the field's manual value. "Use
 * merge result" stays disabled until every conflict chunk is decided.
 *
 * A rich-text field starts in rendered mode: its result frame shows the
 * marked chunk HTML, a placeholder for each undecided conflict chunk.
 * Conflict chunks are decided in source mode.
 */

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

class MergeView {
  constructor(section) {
    this.section = section;
    this.chunks = JSON.parse(section.dataset.chunks);
    this.choice = section.querySelector('[data-merge-result-choice]');
    this.output = section.querySelector('[data-merge-output]');
    this.rendered = section.querySelector('[data-merge-rendered]');
    if (this.rendered) {
      this.renderedChunks = JSON.parse(this.rendered.dataset.renderedChunks);
      this.resultFrame = this.rendered.querySelector('[data-preview="result"]');
      const body = this.resultFrame.srcdoc.indexOf('<body>') + '<body>'.length;
      this.sanitizedResult = this.resultFrame.srcdoc;
      this.documentStart = this.resultFrame.srcdoc.slice(0, body);
      this.documentEnd = '</body></html>';
      section.querySelectorAll('[data-merge-mode]').forEach((button) => {
        button.addEventListener('click', () => this.showMode(button.dataset.mergeMode));
      });
      this.showMode('rendered');
    }
    section.addEventListener('change', () => this.update());
    section.addEventListener('input', () => this.update());
    this.update();
  }

  update() {
    const texts = this.chunks.map((chunk, index) => chunk.result ?? this.conflictText(chunk, index));
    const decided = texts.every((text) => text !== null);
    if (this.choice) {
      this.choice.disabled = !decided;
      if (!decided) {
        this.choice.checked = false;
      }
    }
    if (this.output) {
      this.output.value = decided ? texts.join('') : '';
    }
    if (this.rendered) {
      this.updateRendered(texts);
    }
  }

  showMode(mode) {
    this.section.querySelector('[data-merge-source]').hidden = mode === 'rendered';
    this.rendered.hidden = mode !== 'rendered';
    this.section.querySelectorAll('.btn-group [data-merge-mode]').forEach((button) => {
      button.classList.toggle('active', button.dataset.mergeMode === mode);
    });
  }

  /**
   * Fills the decided conflict chunks into the rendered result; an edited
   * chunk is shown unmarked. Until a conflict chunk is decided, the result
   * is the one sanitized on the server; then it is sanitized here.
   */
  updateRendered(texts) {
    let undecided = 0;
    const html = this.renderedChunks.map((chunk, index) => {
      if (!chunk.conflict) {
        return chunk.result;
      }
      const decision = this.section.querySelector(`[data-chunk="${index}"] input[type="radio"]:checked`)?.value;
      const decided = {
        workspace: chunk.workspace,
        live: chunk.live,
        both: (chunk.workspace ?? '') + (chunk.live ?? ''),
        edit: texts[index],
      }[decision] ?? null;
      if (decided === null) {
        undecided++;
        return chunk.result;
      }
      return decided;
    }).join('');
    const conflicts = this.renderedChunks.filter((chunk) => chunk.conflict).length;
    const srcdoc = undecided === conflicts ? this.sanitizedResult : this.documentStart + sanitize(html) + this.documentEnd;
    if (this.resultFrame.srcdoc !== srcdoc) {
      this.resultFrame.srcdoc = srcdoc;
    }
    this.rendered.querySelector('[data-undecided-count]').textContent = String(undecided);
    this.rendered.querySelector('[data-undecided-hint]').hidden = undecided === 0;
  }

  conflictText(chunk, index) {
    const cell = this.section.querySelector(`[data-chunk="${index}"]`);
    const decision = cell.querySelector('input[type="radio"]:checked')?.value;
    const edit = cell.querySelector('[data-chunk-edit]');
    if (edit) {
      edit.hidden = decision !== 'edit';
    }
    const text = {
      workspace: chunk.workspace,
      live: chunk.live,
      both: chunk.workspace + chunk.live,
      edit: edit?.value,
    }[decision] ?? null;
    cell.querySelector('[data-chunk-result]').textContent = text ?? '';
    return text;
  }
}

document.querySelectorAll('[data-workspacesguard-merge]').forEach((section) => new MergeView(section));
