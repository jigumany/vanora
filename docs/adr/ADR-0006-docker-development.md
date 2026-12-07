# ADR-0006: Docker-based development environment

- **Status:** Accepted
- **Context:** Windows contributors should not install server runtimes on the host.
- **Decision:** Docker Compose runs every application runtime dependency.
- **Alternatives:** Host-installed toolchains; a remote development environment.
- **Advantages:** Repeatable versions and parity across machines.
- **Disadvantages:** Requires a working Docker engine and bind-mount performance tuning.
- **Consequences:** Pin images, health check dependencies, persist state in named volumes.
- **Revisit when:** Team tooling or platform changes make another environment more reliable.
