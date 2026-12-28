<?php

declare(strict_types=1);

namespace App\Domain\Feedback;

use App\Domain\Ownership\AbuseControl;
use App\Domain\Ownership\Capabilities;
use App\Domain\Ownership\PrivateRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class FeedbackController
{
    public function __construct(private AbuseControl $abuse) {}

    public function store(Request $request): JsonResponse
    {
        $this->abuse->honeypot();
        $this->abuse->limit('feedback', 5, 80);
        $data = $request->validate([
            'category' => ['required', 'string', 'in:bug,idea,spam,abuse,privacy,calculation'],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
            'contact' => ['nullable', 'string', 'email:rfc', 'max:254'],
            'contact_consent' => ['exclude_without:contact', 'required_with:contact', 'boolean:strict', 'accepted'],
        ]);
        if (preg_match('/\b(?:WW1|FB1)[\s-]*[a-f0-9]{8}/i', $data['message'])) {
            throw ValidationException::withMessages(['message' => ['Remove private keys from feedback.']]);
        }

        [$code, $fields] = Capabilities::issue(Capabilities::FEEDBACK);
        DB::transaction(function () use ($data, $fields) {
            $id = (string) Str::uuid();
            DB::table('feedback_tickets')->insert($fields + [
                'id' => $id,
                'category' => $data['category'],
                'status' => 'received',
                'message_ciphertext' => Crypt::encryptString($data['message']),
                'created_at' => now(),
            ]);

            if (! empty($data['contact'])) {
                DB::table('feedback_contacts')->insert([
                    'ticket_id' => $id,
                    'email_ciphertext' => Crypt::encryptString($data['contact']),
                    'consented_at' => now(),
                    'expires_at' => now()->addDays(90),
                ]);
            }
        });

        return response()->json(['status_key' => $code, 'status' => 'received'], 201);
    }

    public function status(Request $request): array
    {
        $this->abuse->limit('feedback-status', 20, 200, 300);
        $ticket = Capabilities::verify(Capabilities::FEEDBACK, $request->input('key')) ?? PrivateRequest::deny();

        return [
            'status' => $ticket->status,
            'reply' => $ticket->reply_ciphertext ? Crypt::decryptString($ticket->reply_ciphertext) : null,
        ];
    }
}
