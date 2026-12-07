import { spawn } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const frontendDirectory = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const projectDirectory = resolve(frontendDirectory, '..');
const children = new Set();
let stopping = false;
let exitCode = 0;

function stop(code) {
  if (stopping) return;
  stopping = true;
  exitCode = code;
  for (const child of children) child.kill();
  if (children.size === 0) process.exit(exitCode);
}

function start(command, args, cwd) {
  const child = spawn(command, args, { cwd, stdio: 'inherit' });
  children.add(child);
  child.on('error', error => {
    console.error(`Could not start ${command}: ${error.message}`);
    stop(1);
  });
  child.on('exit', code => {
    children.delete(child);
    if (!stopping) {
      console.error(`${command} stopped unexpectedly.`);
      stop(code ?? 1);
    } else if (children.size === 0) {
      process.exit(exitCode);
    }
  });
}

process.on('SIGINT', () => stop(130));
process.on('SIGTERM', () => stop(143));

start('php', [
  '-d', 'upload_max_filesize=8M',
  '-d', 'post_max_size=48M',
  '-d', 'max_file_uploads=20',
  '-S',
  'localhost:8000',
  '-t',
  resolve(projectDirectory, 'backend', 'public'),
], projectDirectory);
start(process.execPath, [
  resolve(frontendDirectory, 'node_modules', 'vite', 'bin', 'vite.js'),
], frontendDirectory);
