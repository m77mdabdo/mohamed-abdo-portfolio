<?php

namespace App\Ads\Reports;

use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams leads as CSV (UTF-8 with BOM so Excel shows Arabic correctly), 500 rows at a time, so a large export
 * never loads everything into memory. Cells that start with = + - @ are prefixed with ' (CSV formula injection).
 */
final class LeadsCsv
{
    public const COLUMNS = ['id', 'created_at', 'name', 'email', 'phone', 'project_type', 'message', 'lead_stage', 'lead_value',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'click_id_type', 'referrer_host', 'landing_path',
        'campaign', 'landing_page', 'locale'];

    /** @param Builder<ContactMessage> $query */
    public function download(Builder $query, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUMNS, escape: '');
            $query->with(['campaign:id,name', 'landingPage:id,slug'])->orderBy('id')->chunk(500, function ($leads) use ($out) {
                foreach ($leads as $lead) {
                    fputcsv($out, array_map([self::class, 'cell'], $this->row($lead)), escape: '');
                }
            });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** @return array<int, mixed> */
    public function row(ContactMessage $lead): array
    {
        return [
            $lead->id, $lead->created_at?->toDateTimeString(), $lead->name, $lead->email, $lead->phone, $lead->project_type, $lead->message,
            $lead->lead_stage?->value, $lead->lead_value, $lead->utm_source, $lead->utm_medium, $lead->utm_campaign, $lead->utm_content,
            $lead->utm_term, $lead->click_id_type, $lead->referrer_host, $lead->landing_path, $lead->campaign?->name, $lead->landingPage?->slug, $lead->locale,
        ];
    }

    public static function cell(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
