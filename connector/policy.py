"""Fail-closed execution boundary for future adapters, not a task executor."""
from pathlib import Path


class ExecutionPolicy:
    def __init__(self, workspace):
        self.workspace = Path(workspace).resolve(strict=True)
        if not self.workspace.is_dir():
            raise ValueError('Workspace must be an existing directory')

    def authorize(self, operation, path=None):
        # Phase 2 supports local metadata only. No cloud payload can enable execution.
        if operation not in ('capabilities', 'heartbeat', 'reconcile'):
            raise PermissionError('Execution adapter has not been approved')
        if path is not None:
            resolved = Path(path).resolve(strict=True)
            if not resolved.is_relative_to(self.workspace):
                raise PermissionError('Path outside approved workspace')
        return True
