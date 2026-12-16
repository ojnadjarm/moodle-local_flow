import { execSync } from 'node:child_process';

/** Resets the demo before the run when LF_RESET holds the command, e.g. "php local/flow/cli/reset.php". */
export default function reset(): void {
  if (process.env.LF_RESET) execSync(process.env.LF_RESET, { stdio: 'ignore', timeout: 300_000 });
}
