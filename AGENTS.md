# Prevarisc infrastructure

This repository contains the shared Docker and Castor infrastructure. Application code lives in separate repositories, notably `prevarisc-migration/` and `prevarisc-passerelle-platau/`; `prevarisc/` is the frozen, read-only Zend reference.

## Scope and safety

- Make infrastructure changes in this repository. For application bug fixes and features, work in the relevant application's own Git repository.
- Never modify `prevarisc/`.
- Never switch or check out a different branch without explicit user permission.
- Do not add Symfony Messenger, a scheduler, or another feature requiring a long-running worker process; client infrastructure changes are too costly to roll out.
- Commit completed task changes using the Conventional Commits format defined in `GIT_FLOW.md` (`type(scope): description`). Write commit messages in French.

## Validation

- Run Castor commands from this repository root unless a command's documentation says otherwise. See `CASTOR.md` for orchestration and validation tasks.
- Choose checks appropriate to the changed infrastructure. The `run-linters` skill documents application validation; `castor symfony:validate` validates `prevarisc-migration/`, not infrastructure changes.
- The application repository contains the `analyse-legacy` skill for comparing current behavior with the frozen reference.
