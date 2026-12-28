<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ownership\Capabilities;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\Console\Formatter\OutputFormatter;

/** Run only from an access-controlled administrative shell. No HTTP counterpart exists. */
final class Triage extends Command
{
    protected $signature = 'wagewatchers:triage
        {operator : Named local operator}
        {action : inbox, show, reply, or contact}
        {ticket? : Private ticket UUID for single-ticket actions}';

    protected $description = 'Inspect or respond to feedback using a separate, least-privilege operator credential';

    public function handle(): int
    {
        $operator = (string) $this->argument('operator');
        $action = (string) $this->argument('action');
        $ticket = $this->argument('ticket');
        $operatorDigest = Capabilities::digest('feedback-operator', $operator);
        $account = config('app.triage_operators', [])[$operator] ?? null;
        $limit = 'triage-'.$operatorDigest;

        if (PHP_SAPI !== 'cli' || ! $this->input->isInteractive()
            || ! is_array($account) || ! is_string($account['hash'] ?? null) || ! is_array($account['permissions'] ?? null)
            || ! in_array($action, ['inbox', 'show', 'reply', 'contact'], true)
            || ! in_array($action, $account['permissions'] ?? [], true)
            || RateLimiter::tooManyAttempts($limit, 5)
            || ! password_verify((string) $this->secret('Operator passphrase', false), $account['hash'])) {
            RateLimiter::hit($limit, 600);
            $this->audit($operatorDigest, 'denied', null);
            $this->error('Access denied.');

            return self::FAILURE;
        }
        RateLimiter::clear($limit);

        if ($action !== 'inbox' && ! Str::isUuid($ticket)) {
            $this->error('A ticket UUID is required.');

            return self::INVALID;
        }

        $this->audit($operatorDigest, $action, $action === 'inbox' ? null : $ticket);
        if ($action === 'inbox') {
            $rows = DB::table('feedback_tickets')->whereNull('closed_at')->orderBy('created_at')
                ->get(['id', 'category', 'status', 'created_at'])->map(fn ($row) => (array) $row);
            $this->table(['Ticket', 'Category', 'Status', 'Received'], $rows);

            return self::SUCCESS;
        }

        if ($action === 'contact') {
            $email = DB::table('feedback_contacts')->where('ticket_id', $ticket)
                ->where('expires_at', '>', now())->value('email_ciphertext');
            $this->line($email ? $this->display($email) : 'No active permission to follow up.');

            return self::SUCCESS;
        }

        $query = DB::table('feedback_tickets')->where('id', $ticket);
        if ($action === 'show') {
            $row = $query->first(['category', 'status', 'message_ciphertext', 'reply_ciphertext']);
            if (! $row) {
                $this->error('Ticket unavailable.');

                return self::FAILURE;
            }
            $this->line($row->category.' / '.$row->status);
            $this->line($this->display($row->message_ciphertext));
            if ($row->reply_ciphertext) {
                $this->line('Public reply — '.$this->display($row->reply_ciphertext));
            }

            return self::SUCCESS;
        }

        $status = $this->choice('Status', ['received', 'reviewing', 'resolved', 'closed']);
        $reply = trim((string) $this->ask('Public reply without contact details, links, private facts or keys'));
        if (mb_strlen($reply) > 800 || preg_match('/[\p{C}@]|https?:|www\.|\b(?:WW1|FB1)[\s-]*[a-f0-9]{8}/iu', $reply)) {
            $this->error('Reply rejected.');

            return self::INVALID;
        }
        if (! $this->confirm('Replace the visible status and reply for this ticket?')) {
            return self::FAILURE;
        }

        $written = $query->update([
            'status' => $status,
            'reply_ciphertext' => $reply === '' ? null : Crypt::encryptString($reply),
            'closed_at' => in_array($status, ['resolved', 'closed'], true) ? now() : null,
        ]);

        if (! $written) {
            $this->error('Ticket unavailable.');

            return self::FAILURE;
        }
        $this->info('Ticket updated.');

        return self::SUCCESS;
    }

    private function display(string $ciphertext): string
    {
        // Never allow an untrusted message to emit a control sequence or terminal markup.
        return OutputFormatter::escape(preg_replace('/\p{C}+/u', ' ', Crypt::decryptString($ciphertext)));
    }

    private function audit(string $operatorDigest, string $action, ?string $ticket): void
    {
        DB::table('feedback_access_log')->insert([
            'operator_digest' => $operatorDigest,
            'action' => $action,
            'ticket_id' => $ticket,
            'created_at' => now(),
        ]);
    }
}
