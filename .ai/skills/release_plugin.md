# Skill: Release Plugin

This skill outlines the standard operating procedure for releasing a new version of the **NHR Secure** plugin.

## Versioning Definitions
- **Major Release**: Increment the second digit (0.1.0 bump). Example: `1.0.0` -> `1.1.0`.
- **Minor Release**: Increment the third digit (0.0.1 bump). Example: `1.0.0` -> `1.0.1`.

## Prerequisites
- Ensure all tests pass.

## Step 0.5: Release gate
Run every item of the "Release gate" in `CLAUDE.md` on the final code and fix what it finds before bumping the version. At minimum:
```bash
npm run lint && npm run build
composer run phpcs && composer run test:unit
# Production copy, then on a throwaway site: Plugin Check, the endpoint probe
# (python3 .github/security/probe.py … --self-service /2fa), Semgrep and PHPStan.
```
The **PHP Compatibility** workflow (`.github/workflows/php.yml`) must be green on the release PR: PHPCS with PHPCompatibilityWP, and on every PHP version from 7.4 up a syntax check, the unit tests and the runtime smoke test (`wp eval-file .github/ci/smoke.php`). The newest, not yet released PHP version is allowed to fail, but read its log.
Compare the zip size with the previous release and note it in the PR.

## Step 0: Sync Local Branches
Ensure all local branches are up to date with the remote before starting.
```bash
git checkout main && git pull origin main
git checkout dev && git pull origin dev
git checkout staging && git pull origin staging
git checkout dev
```

## Step 1: Sync Branches
Merge the `staging` branch into `dev` to ensure all latest tested changes are included.
```bash
git checkout dev
git merge staging
```

## Step 2: Version Bumping
1. **Main Plugin File**: Update the `Version:` header and the `version` constant in `nhrrob-secure.php`, and `version` in `package.json`. Bump `DB_VERSION` only when a stored shape changed (and add the migration to `Core\Upgrade`).
2. **Readme File**: 
   - Update `Tested up to:` and `Stable tag:` in `readme.txt`.
   - Add a new entry under `== Changelog ==` following the existing format:
     ```text
     = X.Y.Z - DD/MM/YYYY =
     - Few minor bug fixes & improvements
     ```
   - The changelog lines and the Props come from the open `merged-to-dev` issues and their pull requests.
   - Thank each outside contributor with one line, as in 2.4.2: `- Props [name](https://github.com/login) for …`. Take the names from the merged pull requests' "Props" sections.

## Step 3: Commit and PR
1. Commit the version bump:
   ```bash
   git add nhrrob-secure.php readme.txt package.json
   git commit -m "Chore: Bump version to X.Y.Z"
   ```
2. Push and create a Pull Request to `main`:
   ```bash
   git push origin dev
   # Create PR via GitHub CLI
   gh pr create --base main --head dev --title "Release X.Y.Z" --body "Release notes here"
   ```

## Step 4: Approval & Finalize Release
1. **Wait for Approval**: Do NOT proceed until the USER has manually reviewed the PR and explicitly said "yes" or "proceed".
2. **Merge PR**: Once approved, merge the PR into `main`.
3. Checkout `main` and pull changes:
   ```bash
   git checkout main
   git pull origin main
   ```
3. Create a git tag for the version:
   ```bash
   git tag -a vX.Y.Z -m "Release version X.Y.Z"
   git push origin vX.Y.Z
   ```
4. **Publish GitHub Release**:
   ```bash
   gh release create vX.Y.Z --title "X.Y.Z" --notes-file notes.md
   ```
   `notes.md` holds the changelog, then, when outside contributors helped:
   - **Thank you**: two lines per contributor. What they did here, and one true, specific thing about their wider work, from `gh api users/<login>` and `gh search prs --author <login> --merged`. Warm and plain, no flattery, and use their name, never a guessed pronoun.
   - **A haiku** (5, 7 and 5 syllables) about what the release changed, as WordPress ends its release posts.

   These live in the GitHub release only. The readme keeps the one-line `Props`, because every site downloads it.

   ```markdown
   ## Thank you

   **Faisal Ahammad** ([@faisalahammad](https://github.com/faisalahammad)) let you rename the authenticator entry (#42) and made the Settings link follow its menu (#52). Between alert channels for WordPress/smtp and fixes in Gutenberg and Plugin Check, Faisal keeps finding time for Secure. Thank you.

   > *Your phone learns a name,*
   > *a fresh code each half minute,*
   > *the lock is still yours.*
   ```

## Step 5: Close the released issues
After the tag is pushed, close every issue the release shipped:
```bash
gh issue list --label merged-to-dev --state open
```
For each one: run its "After release" checklist, if it has one, on a live site with the new version. Then close it with `Released in X.Y.Z.` and remove the label. An issue whose checklist fails stays open with a comment saying what failed.

## Step 6: Post-Release Sync
Ensure all development branches are in sync with the new release.
1. **Sync Dev**: Merge `main` back into `dev`.
   ```bash
   git checkout dev
   git merge main
   git push origin dev
   ```
2. **Sync Staging**: Merge `main` back into `staging`.
   ```bash
   git checkout staging
   git merge main
   git push origin staging
   ```
3. **Return to Dev**:
   ```bash
   git checkout dev
   ```
