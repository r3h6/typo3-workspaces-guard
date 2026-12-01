export const meta = {
  name: 'openspec-ship',
  description: 'Implement, review, align and archive an OpenSpec 2.x change on branch task/<change> in a git worktree, one commit per step',
  whenToUse: 'An OpenSpec change has been proposed (committed on main or still uncommitted under openspec/changes/<change>/) and should be shipped autonomously. Pass the change name as args, or omit it when exactly one change is active. The branch is left unmerged and unpushed.',
  phases: [
    { title: 'Prepare', detail: 'resolve the change, create branch task/<change> (committing "[DOCS] Add <change>" if uncommitted), add worktree .worktrees/<change>, composer install' },
    { title: 'Implement', detail: 'apply all tasks, test, commit "[TASK] Implement <change>"' },
    { title: 'Review', detail: 'code-review skill at level high on opus; keep only important findings' },
    { title: 'Fix', detail: 'one agent and one "[BUGFIX]" commit per confirmed important finding' },
    { title: 'Align', detail: 'verify the implementation and align the change artifacts to it, commit "[DOCS] Align <change> specs with implementation"' },
    { title: 'Archive', detail: 'commit "[DOCS] Archive <change>" and "[DOCS] Drop spec copies from the archived change", remove the worktree' },
  ],
}

const CHANGE_NAME = /^[a-z0-9][a-z0-9-]*$/
const PROJECT = '/var/www/html'

// Code = any file other than *.md and files under openspec/.
const testRule = change => `Tests: run them only when this step changed code (any file other than *.md files and files under openspec/). If it did not, run none and report testsGreen=true and testResults "skipped: no code change".
When code changed, run only the affected tests: the test classes you added or changed plus those that reference a class you touched (\`grep -rlw <ClassName> Tests/\`). Run them by class name, the functional ones in parallel: \`.Build/bin/phpunit -c Build/UnitTests.xml --filter '<ClassA|ClassB>'\` and \`.Build/bin/paratest -c Build/FunctionalTests.xml --processes=$(nproc) --filter '<ClassA|ClassB>'\`.
Run the full suites instead only when the affected set cannot be bounded: you changed Configuration/, ext_*.php, ext_tables.sql, composer.json, Build/, Tests/Support/ or a test fixture, or more than 40 test classes are affected. Then run \`composer test:unit\` and \`composer test:functional\` (paratest, parallel), never the serial \`test:functional:serial\` or bare phpunit on the whole functional suite. The full functional run takes about 12 minutes, longer than a foreground command may last: start \`composer test:functional > /tmp/functional-${change}.log 2>&1; echo "exit=$?" >> /tmp/functional-${change}.log\` in the background, then repeat the foreground command \`timeout 540 bash -c 'until grep -q "^exit=" /tmp/functional-${change}.log; do sleep 15; done'\` until the log has its exit line. Never report or finish while a test run is still going.
A commit containing code requires the tests chosen this way to have passed on exactly the staged content, after your last code edit; if any fail, do not commit. Do not rerun them unless code changed since the green run. In testResults, name which tests ran (affected classes or full suites) and the summary line of each run.`
// Skills are untracked symlinks into the gitignored .agents/, so worktrees lack them; read them from the main checkout.
const SKILLS = `${PROJECT}/.claude/skills`
const workdirRule = worktree => `Work only in the git worktree ${worktree}: start every Bash command with \`cd ${worktree} &&\`, use absolute paths under it for Read, Edit and Write, and never change files under ${PROJECT} outside it. The only exception: read skill files under ${SKILLS}/ (they are not in the worktree), but never change them. Run all tooling (php, composer, openspec, phpunit) from the worktree.`
const gitRules = branch => `Commit in the worktree on branch ${branch} with the TYPO3 message format from AGENTS.md, matching the style of \`git log -8\`. Stage only files belonging to this step. End the message with the Co-Authored-By line naming the model you are running as, e.g. "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>" or "Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>"; use the attribution line from your system instructions when present. Never pass --no-verify and never touch Change-Id. Do not push, merge or switch branches.`
const AUTONOMY_RULE = `Run autonomously: the OpenSpec skills tell you to pause and ask the user; here nobody answers. When a decision is open, pick the simplest option consistent with the change's design and record it in its design.md. When you are truly blocked, stop and return ok=false with the reason instead of asking.`
const BREAKING_RULE = `Before committing, decide whether the commit is breaking: per AGENTS.md, it removes or changes a public PHP API, the extension's public API, TCA, the database schema, or configuration; or the change's proposal or tasks mark it **BREAKING**. If so, prefix the summary with "[!!!]" (e.g. "[!!!][TASK] Implement <change>") and return breaking=true.`

const STEP = {
  type: 'object',
  properties: {
    ok: { type: 'boolean', description: 'true only if the step fully succeeded and its commit exists (or no commit was needed)' },
    sha: { type: 'string', description: 'commit sha created by this step, empty if none' },
    testsGreen: { type: 'boolean', description: 'true only if the tests the test rule requires passed on the final content of every code commit of this step (or in the final run, if code changed but nothing was committed); true when the step changed no code' },
    testResults: { type: 'string', description: 'which tests ran (affected classes or full suites) and the final summary line of each run, e.g. "affected: OK (81 tests, 300 assertions)", or "skipped: no code change"' },
    summary: { type: 'string' },
    breaking: { type: 'boolean', description: 'true if this step committed with a "[!!!]" prefix' },
  },
  required: ['ok', 'sha', 'testsGreen', 'testResults', 'summary'],
}

// Docs-only steps (prepare, align, archive) never run tests.
const DOCS_STEP = {
  type: 'object',
  properties: { ok: STEP.properties.ok, sha: STEP.properties.sha, summary: STEP.properties.summary },
  required: ['ok', 'sha', 'summary'],
}

// A step counts as done only if it succeeded and reported green tests.
const passed = step => step?.ok && step.testsGreen

const FINDINGS = {
  type: 'object',
  properties: {
    findings: {
      type: 'array',
      items: {
        type: 'object',
        properties: {
          file: { type: 'string' },
          line: { type: 'integer' },
          severity: { enum: ['important', 'pre_existing', 'nit'] },
          summary: { type: 'string' },
          failureScenario: { type: 'string', description: 'concrete input/state leading to the wrong behaviour' },
        },
        required: ['file', 'line', 'severity', 'summary', 'failureScenario'],
      },
    },
  },
  required: ['findings'],
}

// --- Prepare -------------------------------------------------------------
phase('Prepare')
// Reject a malformed argument before the agent creates a branch and worktree for it.
if (args && !CHANGE_NAME.test(args)) return { status: 'aborted', step: 'prepare', reason: `not a change name: "${args}"; pass the bare directory name under openspec/changes/` }
const prep = await agent(
  `Prepare to ship an OpenSpec change on its own branch and worktree. Requested change: ${args ? `"${args}"` : '(none given)'}. Work in ${PROJECT}, which must be on branch main.
1. Inspect \`git status --porcelain --untracked-files=all\`. Allowed uncommitted files are those under openspec/changes/<name>/ (excluding openspec/changes/archive/) and TODO.md. If anything else is uncommitted, fail before committing anything.
2. Resolve the target change: the requested one, or else the single entry of \`.changes\` in \`openspec list --json\`. If there are zero active changes or several and none was requested, fail and list them.
3. Fail if branch task/<change> or directory ${PROJECT}/.worktrees/<change> already exists.
4. \`git switch -c task/<change>\`. If openspec/changes/<change>/ has uncommitted files, commit them as "[DOCS] Add <change>", staging only openspec/changes/<change>/ plus TODO.md if modified. If TODO.md is modified but the change has nothing uncommitted, switch back to main, delete the branch and fail. Uncommitted files of other changes stay uncommitted. Do not run tests. Then \`git switch main\`.
5. \`git worktree add .worktrees/<change> task/<change>\`, then \`composer install --no-interaction\` in that worktree.
6. Confirm \`openspec status --change "<change>" --json\` works when run from the worktree.
7. Report the branch, the absolute worktree path, and \`git -C .worktrees/<change> rev-parse HEAD\` as the base sha.
Commit with the TYPO3 message format from AGENTS.md, matching the style of \`git log -8\`, ending with the Co-Authored-By line naming the model you are running as (use the attribution line from your system instructions when present). Never pass --no-verify and never touch Change-Id. Do not push.`,
  {
    label: 'prepare',
    effort: 'low',
    model: 'haiku',
    schema: {
      type: 'object',
      properties: {
        ok: { type: 'boolean' },
        change: { type: 'string', pattern: '^(?:[a-z0-9][a-z0-9-]*)?$', description: 'bare change name, the directory under openspec/changes/ (e.g. "add-record-copy"), not a sentence; empty if ok is false and no change was resolved' },
        branch: { type: 'string' },
        worktree: { type: 'string' },
        baseSha: { type: 'string' },
        reason: { type: 'string', description: 'why it failed, if ok is false' },
      },
      required: ['ok', 'change', 'branch', 'worktree', 'baseSha', 'reason'],
    },
  },
)
if (!prep?.ok) return { status: 'aborted', step: 'prepare', reason: prep?.reason ?? 'agent failed' }
// Trust the user's argument over the agent's echo of it; validate whatever the agent resolved.
const change = args || prep.change
if (!CHANGE_NAME.test(change)) return { status: 'aborted', step: 'prepare', reason: `not a change name: ${change}` }
const branch = `task/${change}`
const worktree = `${PROJECT}/.worktrees/${change}`
if (prep.branch !== branch || prep.worktree.replace(/\/$/, '') !== worktree) {
  return { status: 'aborted', step: 'prepare', reason: `expected ${branch} in ${worktree}, got ${prep.branch} in ${prep.worktree}` }
}
const WORKDIR_RULE = workdirRule(worktree)
const GIT_RULES = gitRules(branch)
const TEST_RULE = testRule(change)
const range = `${prep.baseSha}..HEAD`
log(`Shipping ${change} on ${branch} in ${worktree} from ${prep.baseSha.slice(0, 7)}`)

// --- Implement -----------------------------------------------------------
phase('Implement')
const impl = await agent(
  `Implement the OpenSpec change "${change}" by following ${SKILLS}/openspec-apply-change/SKILL.md (read it first). ${WORKDIR_RULE} ${AUTONOMY_RULE} Update spec, design and tasks artifacts when implementation reveals they were wrong.
Work through every task and tick it off at the sourcePath and line that \`openspec instructions apply --change "${change}" --json\` returns. Add out-of-scope discoveries to TODO.md as the AGENTS.md workflow describes.
When all tasks are done and tests pass, make exactly one commit "[TASK] Implement ${change}" (prefixed "[!!!]" when breaking) containing code, tests, TODO.md and the change artifacts. ${TEST_RULE} ${BREAKING_RULE} ${GIT_RULES}
If you cannot finish all tasks or get the tests green, do not commit; return ok=false and explain what blocks you.`,
  { label: `implement:${change}`, schema: STEP },
)
if (!passed(impl)) return { status: 'aborted', step: 'implement', change, branch, worktree, testResults: impl?.testResults, reason: impl?.summary ?? 'agent failed' }
log(`Implemented in ${impl.sha.slice(0, 7)}`)

// --- Review --------------------------------------------------------------
phase('Review')
const review = await agent(
  `Review the implementation of OpenSpec change "${change}" for correctness bugs. ${WORKDIR_RULE}
Invoke the Skill tool with skill "code-review" and args "high ${range}". Review exactly the commit range ${range} (\`git diff ${range}\`): if the skill picks a different base or diffs the working tree, override it with that range. The change's artifacts are in openspec/changes/${change}/. Do not pass --fix or --comment, do not call ReportFindings, and change nothing.
Return all of the skill's findings in the requested schema: keep its severity (important, pre_existing or nit), map its summary to summary and its failure scenario to failureScenario. An empty list is a valid answer.`,
  { label: `review:${change}`, model: 'opus', effort: 'high', schema: FINDINGS },
)
if (!review) return { status: 'aborted', step: 'review', change, branch, worktree, implementSha: impl.sha, reason: 'reviewer failed' }
const important = review.findings.filter(f => f.severity === 'important')
// Not fixed here, but returned in full so they can be triaged into TODO.md.
const deferred = review.findings.filter(f => f.severity !== 'important')
const skipped = deferred.length
log(`${important.length} important finding(s); ${skipped} pre-existing or nit finding(s) not fixed`)

// --- Fix -----------------------------------------------------------------
phase('Fix')
const fixes = []
for (const [i, finding] of important.entries()) {
  const fix = await agent(
    `The code review of OpenSpec change "${change}" (\`git diff ${range}\`) reported this important finding:
${JSON.stringify(finding, null, 2)}

${WORKDIR_RULE}
First verify it against the current code (earlier findings may already be fixed) and try to refute it. If it does not hold, change nothing and return ok=true, an empty sha, and why in summary.
If it holds, fix it test first: write a test that reproduces the bug and fails, then make it pass with minimal code. Keep the change artifacts in sync if the fix changes specified behaviour. Make exactly one commit "[BUGFIX] <imperative summary of the fix>" (prefixed "[!!!]" when breaking) whose body says what was wrong and what changed, in the style of the [BUGFIX] commits in \`git log\`. ${TEST_RULE} ${BREAKING_RULE} ${GIT_RULES}
If tests cannot be made green, do not commit and return ok=false.`,
    { label: `fix:${change}:${i + 1}`, schema: STEP },
  )
  if (!passed(fix)) return { status: 'aborted', step: 'fix', change, branch, worktree, implementSha: impl.sha, finding, fixes, testResults: fix?.testResults, reason: fix?.summary ?? 'agent failed' }
  fixes.push({ finding: finding.summary, sha: fix.sha, breaking: Boolean(fix.breaking), summary: fix.summary, testResults: fix.testResults })
}
const fixed = fixes.filter(f => f.sha)
log(`${fixed.length} fixed, ${fixes.length - fixed.length} rejected`)

// --- Align ---------------------------------------------------------------
phase('Align')
const align = await agent(
  `Verify the implementation of OpenSpec change "${change}" (\`git diff ${range}\`) by following ${SKILLS}/openspec-verify-change/SKILL.md (read it first). ${WORKDIR_RULE} ${AUTONOMY_RULE}
Then align the change's artifacts (proposal, design, delta specs, tasks under openspec/changes/${change}/) with what was actually built, including the review fixes: describe the implemented behaviour, decisions and edge cases; keep requirement and scenario structure valid (\`openspec validate "${change}"\` must pass). Do not touch code, tests or anything outside openspec/changes/${change}/.
If verification shows a requirement the code does not implement (a gap, not a wording difference), change nothing and return ok=false naming it.
If anything changed, commit it as "[DOCS] Align ${change} specs with implementation" with a body listing what was aligned. If nothing needed changing, do not commit and return ok=true with an empty sha. Do not run tests. ${GIT_RULES}`,
  { label: `align:${change}`, model: 'sonnet', schema: DOCS_STEP },
)
if (!align?.ok) return { status: 'aborted', step: 'align', change, branch, worktree, implementSha: impl.sha, fixes, reason: align?.summary ?? 'agent failed' }

// --- Archive -------------------------------------------------------------
phase('Archive')
const archive = await agent(
  `Archive the OpenSpec change "${change}". ${WORKDIR_RULE}
1. Check that all tasks are complete in \`openspec list --json\` (completedTasks == totalTasks for "${change}"); fail otherwise.
2. Run \`openspec archive "${change}" --yes --json\`. It syncs the delta specs into openspec/specs/ and moves the change to openspec/changes/archive/<date>-${change}/. Fail if it reports an error. Check that no main spec under openspec/specs/ contains a delta header (## ADDED/MODIFIED/REMOVED/RENAMED Requirements) and that \`openspec validate --specs\` passes.
3. Commit "[DOCS] Archive ${change}" with the move and the synced openspec/specs/ files, mirroring fabbff3 in \`git log\`.
4. \`git rm -r\` openspec/changes/archive/<date>-${change}/specs only and commit "[DOCS] Drop spec copies from the archived change", mirroring c17801e.
Both commits contain only files under openspec/: do not run tests, and fail if anything else would be staged. ${GIT_RULES}
5. Only after both commits exist and the worktree is clean: \`cd ${PROJECT} && git worktree remove .worktrees/${change}\`. Keep the branch.
Return ok=true with the sha of the second commit, and both shas in summary.`,
  { label: `archive:${change}`, model: 'sonnet', schema: DOCS_STEP },
)
if (!archive?.ok) return { status: 'aborted', step: 'archive', change, branch, worktree, implementSha: impl.sha, fixes, alignSha: align.sha, reason: archive?.summary ?? 'agent failed' }

return {
  status: 'done',
  change,
  branch,
  commits: { base: prep.baseSha, implement: impl.sha, fixes: fixed.map(f => f.sha), align: align.sha || null, archive: archive.sha },
  breaking: Boolean(impl.breaking || fixes.some(f => f.breaking)),
  review: { important: important.length, fixed: fixed.length, rejected: fixes.length - fixed.length, skippedNonImportant: skipped, outcomes: fixes.map(f => `${f.sha ? f.sha.slice(0, 7) : 'rejected'}: ${f.finding}`), deferred },
  testResults: fixed.at(-1)?.testResults ?? impl.testResults,
  implementation: impl.summary,
  archive: archive.summary,
}
