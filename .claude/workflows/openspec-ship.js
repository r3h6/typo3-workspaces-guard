export const meta = {
  name: 'openspec-ship',
  description: 'Implement, review and archive an OpenSpec change on the current branch, one commit per step',
  whenToUse: 'An OpenSpec change has been proposed and committed ("[DOCS] Add <change>") and should be shipped autonomously. Pass the change name as args, or omit it when exactly one change is active.',
  phases: [
    { title: 'Prepare', detail: 'commit each uncommitted change spec as "[DOCS] Add <change>", resolve the change' },
    { title: 'Implement', detail: 'apply all tasks, test, commit "[TASK] Implement <change>"' },
    { title: 'Review', detail: 'parallel reviewers per dimension' },
    { title: 'Fix', detail: 'verify findings, apply, commit "[TASK] Address review of <change>"' },
    { title: 'Archive', detail: 'commit "[DOCS] Archive <change>" and "[DOCS] Delete archived <change>"' },
  ],
}

// Code = any file other than *.md and files under openspec/.
const TEST_RULE = `Tests: run them only when this step changed code (any file other than *.md files and files under openspec/). If it did not, run none and report testsGreen=true and testResults "skipped: no code change".
When code changed, run only the affected tests: the test classes you added or changed plus those that reference a class you touched (\`grep -rlw <ClassName> Tests/\`). Run them by class name, the functional ones in parallel: \`.Build/bin/phpunit -c Build/UnitTests.xml --filter '<ClassA|ClassB>'\` and \`.Build/bin/paratest -c Build/FunctionalTests.xml --processes=$(nproc) --filter '<ClassA|ClassB>'\`.
Run the full suites instead only when the affected set cannot be bounded: you changed Configuration/, ext_*.php, ext_tables.sql, composer.json, Build/, Tests/Support/ or a test fixture, or more than 40 test classes are affected. Then run \`composer test:unit\` and \`composer test:functional\` (paratest, parallel), never the serial \`test:functional:serial\` or bare phpunit on the whole functional suite. The full functional run takes about 12 minutes, longer than a foreground command may last: start \`composer test:functional > /tmp/functional.log 2>&1; echo "exit=$?" >> /tmp/functional.log\` in the background, then repeat the foreground command \`timeout 540 bash -c 'until grep -q "^exit=" /tmp/functional.log; do sleep 15; done'\` until the log has its exit line. Never report or finish while a test run is still going.
A commit containing code requires the tests chosen this way to have passed on exactly the staged content, after your last code edit; if any fail, do not commit. Do not rerun them unless code changed since the green run. In testResults, name which tests ran (affected classes or full suites) and the summary line of each run.`
const E2E_RULE = `Tasks that run an e2e scenario with \`Workflow({ name: "e2e" })\` cannot use the Workflow tool, which is unavailable to you. Run them with the scripts of .claude/workflows/e2e/README.md instead: \`E2E_SELECTION=<selection> bash .claude/workflows/e2e/prepare.sh\` (resets the DB and clears logs, which is intended), then \`bash .claude/workflows/e2e/run.sh --run <run-id> --scenario <id>\` per scenario, then \`bash .claude/workflows/e2e/finalize.sh --run <run-id>\`. Judge the recorded evidence in docs/report/<run-id>/ yourself against each scenario's expected outcome in scenarios.json and tick the task only if the task's own condition holds. Do not commit docs/report/. Do not repeat a scenario run unless code changed since.`
const GIT_RULES = `Commit on the current branch with the TYPO3 message format from AGENTS.md, matching the style of \`git log -8\`. Stage only files belonging to this step. End the message with the Co-Authored-By line naming the model you are running as, e.g. "Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>" or "Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>"; use the attribution line from your system instructions when present. Never pass --no-verify and never touch Change-Id. Do not push.`
const BREAKING_RULE = `Before committing, decide whether the commit is breaking: per AGENTS.md, it removes or changes a public PHP API, the assistant's tool API (tool names, arguments, results), TCA, the database schema, or configuration; or the change's proposal or tasks mark it **BREAKING**. If so, prefix the summary with "[!!!]" (e.g. "[!!!][TASK] Implement <change>") and return breaking=true.`

const STEP = {
  type: 'object',
  properties: {
    ok: { type: 'boolean', description: 'true only if the step fully succeeded and its commit exists' },
    sha: { type: 'string', description: 'commit sha created by this step, empty if none' },
    testsGreen: { type: 'boolean', description: 'true only if the tests the test rule requires passed on the final content of every code commit of this step (or in the final run, if code changed but nothing was committed); true when the step changed no code' },
    testResults: { type: 'string', description: 'which tests ran (affected classes or full suites) and the final summary line of each run, e.g. "affected: OK (81 tests, 300 assertions)", or "skipped: no code change"' },
    summary: { type: 'string' },
    breaking: { type: 'boolean', description: 'true if this step committed with a "[!!!]" prefix' },
    changedLines: { type: 'integer', description: 'lines added plus removed by this step\'s commit (git show --shortstat), 0 if none' },
  },
  required: ['ok', 'sha', 'testsGreen', 'testResults', 'summary'],
}

// Docs-only steps (prepare, archive) never run tests.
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
          severity: { enum: ['high', 'medium', 'low'] },
          problem: { type: 'string' },
          failureScenario: { type: 'string', description: 'concrete input/state leading to the wrong behaviour' },
          fix: { type: 'string' },
          inScope: { type: 'boolean', description: 'false if it concerns code or behaviour outside this change' },
        },
        required: ['file', 'line', 'severity', 'problem', 'failureScenario', 'fix', 'inScope'],
      },
    },
  },
  required: ['findings'],
}

const DIMENSIONS = [
  {
    key: 'spec',
    prompt: 'Spec compliance and correctness: does the code implement every requirement and scenario of the change\'s delta specs, design and tasks? Look for missing scenarios, wrong behaviour, unhandled edge cases, swallowed errors, and bugs.',
  },
  {
    key: 'design',
    prompt: 'Code quality against the AGENTS.md coding principles: simplicity (speculative abstraction, needless layers, dead code), clean code (names, function size, magic values, nesting), DRY only where duplication is real, and DDD placement (domain logic in Classes/Domain/, framework concerns at the edges). Report only issues worth changing, not taste.',
  },
  {
    key: 'tests',
    prompt: 'Test coverage: are the spec scenarios covered by unit or functional tests? Look for untested requirements, assertions that cannot fail, tests coupled to implementation details, and fixtures that do not exercise the scenario.',
  },
  {
    key: 'code-review',
    prompt: 'Correctness bugs via Claude Code\'s code-review skill: invoke the Skill tool with skill "code-review" and args "high", and apply it to the commit range given above, not to the (clean) working tree. Do not pass --fix or --comment, and do not call ReportFindings; instead return its verified findings in the requested schema, mapping its summary to problem and its failure scenario to failureScenario.',
  },
]

// --- Prepare -------------------------------------------------------------
phase('Prepare')
const prep = await agent(
  `Prepare to ship an OpenSpec change. Requested change: ${args ? `"${args}"` : '(none given)'}.
1. Inspect \`git status --porcelain --untracked-files=all\`. Allowed uncommitted files are those under openspec/changes/<name>/ (excluding openspec/changes/archive/) and TODO.md. If anything else is uncommitted, fail before committing anything: it must not leak into the step commits.
2. Resolve the target change: the requested one, or else the single active change from \`openspec list --json\`. If there are zero active changes, fail. If there are several, still do step 3, then fail and list them so the user can pass one.
3. Commit every change with uncommitted files separately, one commit "[DOCS] Add <name>" each, staging only openspec/changes/<name>/. Stage TODO.md together with the target change's commit; if the target has nothing uncommitted but TODO.md does, fail. These commits contain only docs and specs: do not run tests. ${GIT_RULES}
4. Confirm \`openspec status --change "<change>" --json\` works for the target and the tree is now clean.
5. Report the current branch and \`git rev-parse HEAD\` (after these commits) as the base sha.`,
  {
    label: 'prepare',
    effort: 'low',
    model: 'haiku',
    schema: {
      type: 'object',
      properties: {
        ok: { type: 'boolean' },
        change: { type: 'string', pattern: '^[a-z0-9][a-z0-9-]*$', description: 'bare change name, the directory under openspec/changes/ (e.g. "add-record-copy"), not a sentence' },
        branch: { type: 'string' },
        baseSha: { type: 'string' },
        reason: { type: 'string', description: 'why it failed, if ok is false' },
      },
      required: ['ok', 'change', 'branch', 'baseSha', 'reason'],
    },
  },
)
if (!prep?.ok) return { status: 'aborted', step: 'prepare', reason: prep?.reason ?? 'agent failed' }
// Trust the user's argument over the agent's echo of it; validate whatever the agent resolved.
const change = args || prep.change
if (!/^[a-z0-9][a-z0-9-]*$/.test(change)) return { status: 'aborted', step: 'prepare', reason: `not a change name: ${change}` }
log(`Shipping ${change} on ${prep.branch} from ${prep.baseSha.slice(0, 7)}`)

// --- Implement -----------------------------------------------------------
phase('Implement')
const impl = await agent(
  `Implement the OpenSpec change "${change}" autonomously by following .claude/skills/openspec-apply-change/SKILL.md (read it first). Do not ask the user anything: when a decision is open, pick the simplest option consistent with the design and record it in the change's design.md. Update spec, design and tasks artifacts when implementation reveals they were wrong.
Work through every task and tick it off in tasks.md. ${E2E_RULE} Add out-of-scope discoveries to TODO.md as the AGENTS.md workflow describes.
When all tasks are done and tests pass, make exactly one commit "[TASK] Implement ${change}" (prefixed "[!!!]" when breaking) containing code, tests, TODO.md and the change artifacts. ${TEST_RULE} ${BREAKING_RULE} ${GIT_RULES}
If you cannot finish all tasks or get the tests green, do not commit; return ok=false and explain what blocks you.`,
  { label: `implement:${change}`, schema: STEP },
)
if (!passed(impl)) return { status: 'aborted', step: 'implement', change, testResults: impl?.testResults, reason: impl?.summary ?? 'agent failed' }
log(`Implemented in ${impl.sha.slice(0, 7)}`)

// --- Review --------------------------------------------------------------
const range = `${prep.baseSha}..HEAD`
// A small change gets a single combined reviewer instead of four overlapping ones.
const SMALL_CHANGE_LINES = 150
const dimensions = impl.changedLines > 0 && impl.changedLines < SMALL_CHANGE_LINES
  ? [{ key: 'combined', prompt: DIMENSIONS.slice(0, 3).map(d => d.prompt).join('\nAlso: ') }]
  : DIMENSIONS
const reviews = await parallel(dimensions.map(d => () => agent(
  `Review the implementation of OpenSpec change "${change}" (diff: \`git diff ${range}\`; artifacts in openspec/changes/${change}/). Read the surrounding code as needed.
Focus: ${d.prompt}
Report only findings you have checked against the code and can back with a concrete failure scenario. Mark findings about code outside this change as inScope=false. Change nothing. An empty list is a valid answer.`,
  { label: `review:${d.key}`, phase: 'Review', model: 'sonnet', schema: FINDINGS },
)))
// Low-severity findings are taste; they do not justify a fix round.
const findings = reviews.flatMap((r, i) => (r?.findings ?? []).map(f => ({ ...f, dimension: dimensions[i].key })))
  .filter(f => f.severity !== 'low')
const failedReviewers = reviews.filter(r => !r).length
if (failedReviewers) log(`${failedReviewers} reviewer(s) failed; their dimensions are not covered`)
log(`${findings.length} finding(s) reported`)

// --- Fix -----------------------------------------------------------------
phase('Fix')
let fix = { ok: true, sha: '', testsGreen: true, testResults: impl.testResults, summary: 'no findings' }
if (findings.length) {
  fix = await agent(
    `Reviewers reported these findings on OpenSpec change "${change}" (diff: \`git diff ${range}\`):
${JSON.stringify(findings, null, 2)}

For each finding, first verify it against the code and try to refute it; discard it if it does not hold.
- Confirmed and inScope: fix it, adding or adjusting tests.
- Confirmed but out of scope: add a one-line TODO.md entry (from: ${change} review) instead of fixing it.
Keep the change artifacts in sync if a fix changes specified behaviour.
If anything changed, make one commit "[TASK] Address review of ${change}" (prefixed "[!!!]" when breaking) with a body listing what was fixed. ${TEST_RULE} ${BREAKING_RULE} ${GIT_RULES}
If nothing needed changing, do not commit and return ok=true with an empty sha. If tests cannot be made green, do not commit and return ok=false.
In summary, list each finding as fixed / deferred to TODO / rejected, with a short reason.`,
    { label: `fix:${change}`, schema: STEP },
  )
  if (!passed(fix)) return { status: 'aborted', step: 'fix', change, implementSha: impl.sha, findings, testResults: fix?.testResults, reason: fix?.summary ?? 'agent failed' }
}

// --- Archive -------------------------------------------------------------
phase('Archive')
const archive = await agent(
  `Archive the OpenSpec change "${change}" autonomously by following .claude/skills/openspec-archive-change/SKILL.md (read it first). Do not ask the user anything: all tasks must be complete (fail otherwise) and delta specs are synced into openspec/specs/.
Then make two commits, mirroring earlier changes in \`git log\`:
1. "[DOCS] Archive ${change}" — the move to openspec/changes/archive/<date>-${change}/ plus the synced openspec/specs/ files.
2. "[DOCS] Delete archived ${change}" — \`git rm -r\` of that archive directory only.
Both commits contain only files under openspec/: do not run tests, and fail if anything else would be staged. ${GIT_RULES}
Return ok=true with the sha of the second commit, and both shas in summary.`,
  { label: `archive:${change}`, model: 'sonnet', schema: DOCS_STEP },
)
if (!archive?.ok) return { status: 'aborted', step: 'archive', change, implementSha: impl.sha, fixSha: fix.sha, reason: archive?.summary ?? 'agent failed' }

return {
  status: 'done',
  change,
  branch: prep.branch,
  commits: { implement: impl.sha, reviewFixes: fix.sha || null, archive: archive.sha },
  breaking: Boolean(impl.breaking || fix.breaking),
  review: { reported: findings.length, uncoveredDimensions: failedReviewers, outcome: fix.summary },
  testResults: fix.testResults,
  implementation: impl.summary,
}
