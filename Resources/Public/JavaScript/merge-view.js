/**
 * Merge view of the resolve dialog: joins the merged chunks and the
 * decided conflict chunks of a text field into its merge result, shows it
 * per conflict chunk and writes it into the field's manual value. "Use
 * merge result" stays disabled until every conflict chunk is decided.
 */
class MergeView {
  constructor(section) {
    this.section = section;
    this.chunks = JSON.parse(section.dataset.chunks);
    this.choice = section.querySelector('[data-merge-result-choice]');
    this.output = section.querySelector('[data-merge-output]');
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
