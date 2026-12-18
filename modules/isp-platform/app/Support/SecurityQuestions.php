<?php
namespace App\Support;

use Illuminate\Support\Str;

/** Registration-time security prompts used only for account recovery. Answers are never stored in plain text. */
final class SecurityQuestions
{
    /** @var array<string,string> */
    private const OPTIONS = [
        'first_school' => 'What was the name of your first school?',
        'childhood_street' => 'What was the name of the street where you grew up?',
        'first_pet' => 'What was the name of your first pet?',
        'favorite_teacher' => 'What was the name of a teacher you remember well?',
        'first_job' => 'What was your first job?',
        'birth_city' => 'In which town or city were you born?',
        'favorite_book' => 'What was a favourite book when you were younger?',
        'favorite_place' => 'What is the name of a place that is special to you?',
        'first_car' => 'What was the make of your first car?',
        'memorable_person' => 'What was the first name of a person who inspired you?',
    ];

    /** @return array<string,string> */
    public static function options(): array
    {
        return self::OPTIONS;
    }

    public static function valid(string $key): bool
    {
        return array_key_exists($key, self::OPTIONS);
    }

    /** A keyed, per-account digest prevents a database reader from testing common answers offline. */
    public static function answerHash(int $userId, string $answer): string
    {
        $normal = mb_strtolower(Str::squish($answer), 'UTF-8');
        return hash_hmac('sha256', $userId."\0".$normal, (string) config('app.key'));
    }
}
