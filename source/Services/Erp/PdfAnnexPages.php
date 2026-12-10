<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use setasign\Fpdi\Fpdi;

/**
 * Páginas dos anexos dentro da prestação de contas (ADR 0749, pedido do Djalma em 04/12/2026: "a conta da Copasa e em
 * seguida o comprovante de pagamento do banco").
 *
 * - PDF que o FPDI gratuito não lê (PDF 1.5+ com object streams, o formato de quase todo boleto, conta de consumo e
 *   comprovante de banco): uma cópia legível é feita por uma ferramenta do servidor, se houver (qpdf; senão o
 *   Ghostscript), sem shell (proc_open com lista de argumentos) e com tempo máximo. Sem ferramenta, o anexo continua
 *   citado como antes, sem quebrar o PDF.
 * - Foto (JPG, PNG, WebP) que precisa vir depois de um PDF entra como página A4 própria, convertida para JPEG pelo GD
 *   (fundo branco, até 2000 px no maior lado), para a ordem documento → comprovante valer também em anexos mistos.
 *
 * As cópias ficam na pasta temporária do sistema com nome pelo sha1 do caminho e da data do arquivo (reaproveitadas
 * entre PDFs do mesmo mês) e não saem do servidor.
 */
final class PdfAnnexPages
{
    public const TIMEOUT_SECONDS = 60;
    public const MAX_IMAGE_SIDE = 2000;
    /** Pastas onde procurar as ferramentas (Docker, Linux da hospedagem e Mac com Homebrew); o PATH não chega na hospedagem. */
    public const DIRS = ['/usr/bin', '/usr/local/bin', '/bin', '/opt/homebrew/bin'];

    /**
     * Argumentos de cada ferramenta (regra pura): qpdf desfaz os object streams; o Ghostscript regrava em PDF 1.4.
     * @return list<string>
     */
    public static function command(string $tool, string $binary, string $in, string $out): array
    {
        return match ($tool) {
            'qpdf' => [$binary, '--object-streams=disable', '--decrypt', '--', $in, $out],
            'gs' => [$binary, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pdfwrite', '-dCompatibilityLevel=1.4', '-o', $out, $in],
            default => throw new \InvalidArgumentException('Ferramenta de PDF desconhecida.'),
        };
    }

    /** O FPDI gratuito consegue abrir o arquivo? */
    public static function readable(string $path): bool
    {
        if ($path === '' || !is_file($path)) {
            return false;
        }
        try {
            return (new Fpdi())->setSourceFile($path) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Caminho de um PDF que o FPDI lê: o próprio arquivo ou uma cópia convertida; null = só citar. */
    public static function readablePdf(string $path): ?string
    {
        if (self::readable($path)) {
            return $path;
        }
        if ($path === '' || !is_file($path) || !self::canRun()) {
            return null;
        }
        $out = self::cachePath($path, 'pdf');
        if (is_file($out) && self::readable($out)) {
            return $out;
        }
        foreach (['qpdf', 'gs'] as $tool) {
            $binary = self::binary($tool);
            if ($binary === null) {
                continue;
            }
            @unlink($out);
            if (self::run(self::command($tool, $binary, $path, $out)) && self::readable($out)) {
                return $out;
            }
        }
        @unlink($out);
        return null;
    }

    /** Foto pronta para virar página (JPEG com fundo branco); null = sem GD ou imagem inválida. */
    public static function jpeg(string $path): ?string
    {
        if ($path === '' || !is_file($path) || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $out = self::cachePath($path, 'jpg');
        if (is_file($out) && filesize($out) > 0) {
            return $out;
        }
        $image = @imagecreatefromstring((string)file_get_contents($path));
        if ($image === false) {
            return null;
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, self::MAX_IMAGE_SIDE / max($w, $h, 1));
        $tw = max(1, (int)round($w * $scale));
        $th = max(1, (int)round($h * $scale));
        $canvas = imagecreatetruecolor($tw, $th);
        imagefill($canvas, 0, 0, (int)imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $tw, $th, $w, $h);
        $ok = imagejpeg($canvas, $out, 85);
        imagedestroy($image);
        imagedestroy($canvas);
        return $ok && is_file($out) ? $out : null;
    }

    /**
     * Área da foto numa página A4 retrato em mm (regra pura): cabe inteira dentro das margens, sem aumentar além do
     * tamanho a 150 dpi, centrada no alto da página.
     * @return array{x:float, y:float, w:float, h:float}
     */
    public static function fit(int $widthPx, int $heightPx, float $pageW = 210.0, float $pageH = 297.0, float $margin = 12.0, float $bottom = 16.0): array
    {
        $boxW = $pageW - 2 * $margin;
        $boxH = $pageH - $margin - $bottom;
        $natW = max(1, $widthPx) * 25.4 / 150;
        $natH = max(1, $heightPx) * 25.4 / 150;
        $scale = min(1, $boxW / $natW, $boxH / $natH);
        $w = round($natW * $scale, 2);
        $h = round($natH * $scale, 2);
        return ['x' => round(($pageW - $w) / 2, 2), 'y' => $margin, 'w' => $w, 'h' => $h];
    }

    public static function binary(string $tool): ?string
    {
        foreach (self::DIRS as $dir) {
            $candidate = rtrim($dir, '/') . '/' . $tool;
            if (@is_file($candidate) && @is_executable($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    private static function canRun(): bool
    {
        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        return function_exists('proc_open') && !in_array('proc_open', $disabled, true);
    }

    private static function cachePath(string $path, string $extension): string
    {
        return rtrim(sys_get_temp_dir(), '/') . '/connect-anexo-' . sha1($path . '|' . (string)@filemtime($path) . '|' . (string)@filesize($path)) . '.' . $extension;
    }

    /** @param list<string> $command */
    private static function run(array $command): bool
    {
        if (!function_exists('proc_open')) {
            return false;
        }
        $process = @proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (!is_resource($process)) {
            return false;
        }
        $deadline = microtime(true) + self::TIMEOUT_SECONDS;
        do {
            $status = proc_get_status($process);
            if (!$status['running']) {
                proc_close($process);
                return true;   // o qpdf sai com 3 quando só avisa; quem decide é o readable() da cópia
            }
            usleep(100000);
        } while (microtime(true) < $deadline);
        proc_terminate($process, 9);
        proc_close($process);
        return false;
    }
}
