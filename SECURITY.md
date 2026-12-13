# Security

## Report a vulnerability

Do not open a public issue for a vulnerability.

Use GitHub private vulnerability reporting: open the **Security** tab of this repository and select **Report a vulnerability**.

Include these items:

- The package and its version.
- The runner (`interpreter`, `process`, `workerd` or `cloudflare`).
- A program or a request that shows the fault.
- What you expected and what occurred.

## What counts

- A program that reads or changes data of the host outside its tools.
- A program that calls a tool that the caller is not permitted to call.
- A program that stops the host process, or that goes far past its time or memory limit.
- A secret (token, account ID) that a command prints or writes to a wrong place.

## What each runner protects

The documentation gives the isolation of each runner and its known limits: <https://codemode-laravel.meirdick.com/docs/security/>

## Supported versions

Only the newest release gets fixes before version 1.0.
