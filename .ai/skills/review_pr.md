# Skill: Review a Pull Request

How a pull request into `dev` is reviewed, whoever or whatever wrote it. The goal is the one in `CLAUDE.md`, "How we like changes": secure first, then minimal. Robin merges; the review ends at an approval or a change request.

## Step 1: Is it wanted?

Open the issue the pull request names.

- **Labelled `help wanted`:** go on.
- **No issue, or `needs-triage`:** thank the contributor, say the issue hasn't been checked yet, and leave the pull request for Robin to decide. If he says no, close it kindly and record the decision under "Decided" in `.ai/PRD.md`.
- **Wider than the issue:** only the issue's scope is reviewed. The rest goes into a request to trim.

## Step 2: Small or large?

- **Small:** docs, CI, wording, or under about 100 changed lines, and nothing from the blocker list in `CLAUDE.md` (sign-in, two-factor, sessions, lockouts, address rules, secrets, REST gates, file actions). Review the diff directly.
- **Large or security-sensitive:** before reading the diff, write the smallest version you would merge, from the issue alone, on a branch of your own. Then compare. Reading a large diff first pulls the review towards its size and design. Your own version answers "is all of this needed?"

## Step 3: Check it

- Run `npm run lint`, `composer run phpcs` and `composer run test:unit` on the branch, and confirm CI is green. If CI fails for a reason outside the pull request, fix that in `dev`, then rerun it.
- Read every changed line for escaping, sanitizing, nonces and capability checks, and look for anything that could lock the owner out or slow every request.
- Test it in a real browser on a local site (Playwright), including the path the change could break. Take screenshots of any UI change, in light and dark.
- Check that the pull request follows the template, says what it left out, and carries Props.

## Step 4: Answer

Open with a real thank-you that names something the contributor did well.

- **Good to go:** approve, saying what was tested. Add the "After release" checklist to the issue when something can only be checked on a live site. Tell Robin it is ready to merge.
- **Needs changes:** request changes, with inline comments on the lines concerned. Ask for less code rather than more, and say gently that small pull requests are the quickest to review and merge.
- **Needs a different shape:** when the changes are large, also open a draft pull request with your version, marked "reference, not for merging", and close it once the contributor's pull request lands. Their pull request is the one merged, with their Props.

## Step 5: After the merge

`merged-to-dev.yml` labels the issue. Check that it now shows `merged-to-dev` and not `help wanted`. The release closes it (the shared `plugin-release` skill, Step 6).
