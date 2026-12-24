<?php

namespace App\TourAnnouncement;

use App\Models\Participant;
use InvalidArgumentException;

/**
 * Quem já comprou cada show, pelo arquivo de --excluir-hashes (spec
 * 2026-12-24-divulgacao-turne-teatros-design, DT8). Uma linha por hash:
 * "CHAVE;sha256" tira aquele show, e só "sha256" tira todos. O hash é do
 * e-mail normalizado. O arquivo nunca tem e-mail em claro, e as mensagens de
 * erro nunca mostram o conteúdo da linha.
 */
final class PurchasedHashes
{
    /**
     * @param  array<string, array<string, true>>  $byShow
     * @param  array<string, true>  $everyShow
     */
    private function __construct(
        private readonly array $byShow,
        private readonly array $everyShow,
    ) {}

    public static function none(): self
    {
        return new self([], []);
    }

    /**
     * @throws InvalidArgumentException quando o arquivo não abre ou uma linha não serve
     */
    public static function fromFile(string $path): self
    {
        $lines = is_file($path) && is_readable($path) ? file($path, FILE_IGNORE_NEW_LINES) : false;

        if ($lines === false) {
            throw new InvalidArgumentException("Não consegui ler o arquivo de hashes: {$path}.");
        }

        return self::fromLines($lines);
    }

    /**
     * @param  list<string>  $lines
     *
     * @throws InvalidArgumentException com o número da linha que não serve
     */
    public static function fromLines(array $lines): self
    {
        $keys = array_keys(config('tour_announcement.shows'));
        $byShow = [];
        $everyShow = [];

        foreach ($lines as $index => $line) {
            $number = $index + 1;
            $line = trim($line, " \t\r\n\0\x0B\u{FEFF}");

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            // Nunca e-mail em claro: o arquivo inteiro é recusado
            if (str_contains($line, '@')) {
                throw new InvalidArgumentException("O arquivo de hashes tem um e-mail em claro na linha {$number}. Ele só pode ter hashes.");
            }

            $parts = explode(';', $line);

            if (count($parts) > 2) {
                throw new InvalidArgumentException("A linha {$number} do arquivo de hashes está fora do formato CHAVE;sha256 ou sha256.");
            }

            $hash = strtolower(trim(array_pop($parts)));
            $key = $parts === [] ? null : strtoupper(trim($parts[0]));

            if (preg_match('/^[0-9a-f]{64}$/', $hash) !== 1) {
                throw new InvalidArgumentException("A linha {$number} do arquivo de hashes não tem um sha256 válido (64 caracteres hexadecimais).");
            }

            if ($key === null) {
                $everyShow[$hash] = true;
            } elseif (in_array($key, $keys, true)) {
                $byShow[$key][$hash] = true;
            } else {
                throw new InvalidArgumentException("A linha {$number} do arquivo de hashes tem uma chave de show que não existe. As chaves são: ".implode(', ', $keys).'.');
            }
        }

        return new self($byShow, $everyShow);
    }

    public static function hash(string $email): string
    {
        return hash('sha256', Participant::normalizeEmail($email));
    }

    public function bought(string $showKey, string $email): bool
    {
        $hash = self::hash($email);

        return isset($this->everyShow[$hash]) || isset($this->byShow[$showKey][$hash]);
    }

    /**
     * Quantas linhas valem, para o resumo do comando.
     */
    public function count(): int
    {
        return count($this->everyShow) + array_sum(array_map('count', $this->byShow));
    }
}
