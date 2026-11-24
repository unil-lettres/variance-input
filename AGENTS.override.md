# Isolated Variance local lane

This worktree belongs to Variance, operation #326 in unil-ops. Read the project
context and policy from the mapped agents repository. The user session is authoritative.
Use `python3 ops/local-lane/lane.py` for this local runtime; do not use the root
historical Compose files to start it. No deployment is implied by this worktree.
Keep `.lane/` private and ignored. Never connect this lane to production/staging
databases, NAS mounts, queues, credentials or the standalone legacy stack.
Use independent synthetic/copied data. No production migration is authorized.
The maintenance branch preserves production source plus explicit overlays;
the refactor branch includes the separately qualified #108 local candidate.
For a hotfix, use the maintenance branch and reconcile mounted files as well as
image contents. Review fresh host drift, recovery and an execution window before
any real deployment. Port 18181/18182 is local only. Preserve other worktrees.
