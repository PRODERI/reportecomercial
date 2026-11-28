// ecosystem.config.cjs
const cwd = '/home/acoficum-infocomercial/htdocs/infocomercial.acoficum.org';
const php = '/usr/bin/php8.4';

module.exports = {
  apps: [
    {
      // Colas: correos, webhook a Alena Diligence, firmas de actas.
      name: 'infocomercial-worker',
      cwd,
      script: 'artisan',
      interpreter: php,
      args: 'queue:work --sleep=3 --tries=3 --backoff=60 --max-time=3600',
      instances: 1,
      autorestart: true,
      max_memory_restart: '512M',
      kill_timeout: 60000,
      out_file: `${cwd}/storage/logs/worker.log`,
      error_file: `${cwd}/storage/logs/worker-error.log`,
      merge_logs: true,
      time: true,
    },
    {
      // Scheduler: respaldos, recordatorios y comandos de soporte (routes/console.php).
      name: 'infocomercial-scheduler',
      cwd,
      script: 'artisan',
      interpreter: php,
      args: 'schedule:work',
      instances: 1,
      autorestart: true,
      out_file: `${cwd}/storage/logs/scheduler.log`,
      error_file: `${cwd}/storage/logs/scheduler-error.log`,
      merge_logs: true,
      time: true,
    },
  ],
};