"""Compatibility names for the existing Laravel/Medite shared mounts.

This module does not authorize requests, select files, or resolve symlinks.
Canonical path and task-ownership hardening belongs to the separate boundary
review; no independent environment root override is introduced here.
"""

from __future__ import annotations

from dataclasses import dataclass
from pathlib import Path


@dataclass(frozen=True)
class ArtifactPaths:
    uploads: Path = Path('/app/uploads')
    editorial_uploads: Path = Path('/app/storage_public/uploads')

    @property
    def comparison_exports(self) -> Path:
        return self.editorial_uploads / 'comparisons'

    def comparison_artifact(self, comparison_id, suffix: str) -> Path:
        return self.comparison_exports / f'{comparison_id}{suffix}'

    def comparison_url(self, comparison_id, suffix: str) -> str:
        return f'/storage/uploads/comparisons/{comparison_id}{suffix}'

    def component_mirror(self, output_directory: Path) -> Path | None:
        # Preserve the existing lexical mapping, including a root-level output.
        # Calling resolve() here would change symlink and mount-alias behavior.
        try:
            relative = output_directory.relative_to(self.uploads)
        except ValueError:
            return None
        return self.editorial_uploads / relative
