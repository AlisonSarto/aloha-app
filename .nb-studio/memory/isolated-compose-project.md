---
name: Use isolated Docker Compose projects for local verification
description: Give local Compose runs unique project names to avoid reusing a running Aloha App stack.
type: feedback
modified: 2026-12-14
---
Always start local containers with a task-specific Compose project name and an explicit compose file. The Docker daemon may already have an Aloha App stack using the default project name, and Compose can recreate that stack instead of making an isolated test environment.

**Why:** A task checkout shares the Docker daemon with other Aloha App environments.

**How to apply:** Pass `--project-name <task-name> --project-directory "$PWD" -f "$PWD/docker-compose.yml"` and choose unused app and database ports.
