<?php

namespace App\Enums;

/** Why printing failed. A fixed list, so nobody types customer details into a permanent record. */
enum PrintFailure: string
{
    case PaperOrInk = 'paper_or_ink';
    case PaperJam = 'paper_jam';
    case PrinterOffline = 'printer_offline';
    case PoorQuality = 'poor_quality';
    case DocumentProblem = 'document_problem';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PaperOrInk => 'Out of paper or ink',
            self::PaperJam => 'Paper jam',
            self::PrinterOffline => 'Printer not responding',
            self::PoorQuality => 'Poor print quality',
            self::DocumentProblem => 'Problem with the document',
            self::Other => 'Something else',
        };
    }
}
