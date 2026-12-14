<?php

declare(strict_types=1);

namespace App\UserInterface\Cli;

use App\Core\Application\Jwt\JwtRefusedException;
use App\Core\Application\Jwt\VerifiedJwt;
use App\Core\Application\Jwt\VerifyJwtHandler;
use App\Core\Application\Jwt\VerifyJwtQuery;
use App\Core\Application\Jwt\VerifyJwtWithKeySetHandler;
use App\Core\Application\Jwt\VerifyJwtWithKeySetQuery;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Verifies a JWT with a JWK, or with a JWK Set. The command checks itself that exactly one of `--key` and `--jwks`,
 * the type and the token are given, that `--alg` is not given with `--jwks`, and that exactly one of `--iss` and
 * `--no-iss`, and exactly one of `--aud` and `--no-aud`, are given: Symfony Console declares them optional, so that a
 * missing one is refused with the reason `invalid_usage`. The command has no clock: only the handlers read the current
 * instant.
 */
#[AsCommand(name: 'app:jwt:verify', description: 'Verifies a JWT with a JWK or a JWK Set')]
final class VerifyJwtConsoleCommand extends Command
{
    // `UserInterface` does not reach `Core/Domain`: the only reason of its own is written here.
    private const string INVALID_USAGE = 'invalid_usage';

    public function __construct(
        private readonly VerifyJwtHandler $handler,
        private readonly VerifyJwtWithKeySetHandler $keySetHandler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('key', null, InputOption::VALUE_OPTIONAL, 'Path of a file that holds a JWK, private or public')
            ->addOption('jwks', null, InputOption::VALUE_OPTIONAL, 'Path of a file that holds a JWK Set, instead of --key')
            ->addOption('alg', null, InputOption::VALUE_OPTIONAL, 'HS256, RS256 or ES256, when the JWK has no "alg"; not with --jwks')
            ->addOption('typ', null, InputOption::VALUE_OPTIONAL, 'The expected type of the JWT, for example JWT')
            ->addOption('iss', null, InputOption::VALUE_OPTIONAL, 'The expected issuer')
            ->addOption('no-iss', null, InputOption::VALUE_NONE, 'Expect no issuer')
            ->addOption('aud', null, InputOption::VALUE_OPTIONAL, 'The expected audience')
            ->addOption('no-aud', null, InputOption::VALUE_NONE, 'Expect no audience')
            ->addOption('no-exp', null, InputOption::VALUE_NONE, 'Do not require an expiration')
            ->addOption('leeway', null, InputOption::VALUE_OPTIONAL, 'The leeway in seconds, from 0 to 300 (default: 30)')
            ->addArgument('token', InputArgument::OPTIONAL, 'The JWT');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $query = self::query($input);
        if ($query === null) {
            return self::refuse(
                $output,
                self::INVALID_USAGE,
                'The command needs either --key or --jwks without --alg, --typ, the token, either --iss or --no-iss, either --aud or --no-aud, an integer --leeway and a readable key file.',
            );
        }

        try {
            $jwt = $this->verify($query);
        } catch (JwtRefusedException $refusal) {
            return self::refuse($output, $refusal->reason, $refusal->getMessage());
        }

        $output->writeln($jwt->headerJson, OutputInterface::OUTPUT_RAW);
        $output->writeln($jwt->claimsJson, OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }

    private function verify(VerifyJwtQuery|VerifyJwtWithKeySetQuery $query): VerifiedJwt
    {
        return $query instanceof VerifyJwtQuery ? ($this->handler)($query) : ($this->keySetHandler)($query);
    }

    /**
     * @return VerifyJwtQuery|VerifyJwtWithKeySetQuery|null the query with the JWK of `--key`, or with the JWK Set of
     *                                                      `--jwks`; null when an input is missing, the leeway is not
     *                                                      an integer, or an expectation and its dispensation are both
     *                                                      given or both missing
     */
    private static function query(InputInterface $input): VerifyJwtQuery|VerifyJwtWithKeySetQuery|null
    {
        $type = self::option($input, 'typ');
        $token = $input->getArgument('token');
        $leeway = self::leeway(self::option($input, 'leeway'));
        if ($type === null || !\is_string($token) || $leeway === false
            || !self::isGivenOrDispensed($input, 'iss') || !self::isGivenOrDispensed($input, 'aud')) {
            return null;
        }

        $keySetPath = self::option($input, 'jwks');

        return $keySetPath === null
            ? self::keyQuery($input, $token, $type, $leeway)
            : self::keySetQuery($input, $keySetPath, $token, $type, $leeway);
    }

    /**
     * @return VerifyJwtQuery|null the query, or null when the key file is not given or cannot be read
     */
    private static function keyQuery(InputInterface $input, string $token, string $type, int $leeway): ?VerifyJwtQuery
    {
        $jwk = self::readFile(self::option($input, 'key'));
        if ($jwk === null) {
            return null;
        }

        return new VerifyJwtQuery(
            $token,
            $jwk,
            self::option($input, 'alg'),
            $type,
            self::option($input, 'iss'),
            self::option($input, 'aud'),
            self::isExpirationRequired($input),
            $leeway,
        );
    }

    /**
     * @return VerifyJwtWithKeySetQuery|null the query, or null when the key set file cannot be read, or when `--key`
     *                                       or `--alg` is given too
     */
    private static function keySetQuery(InputInterface $input, string $keySetPath, string $token, string $type, int $leeway): ?VerifyJwtWithKeySetQuery
    {
        $jwkSet = self::readFile($keySetPath);
        if ($jwkSet === null || self::option($input, 'key') !== null || self::option($input, 'alg') !== null) {
            return null;
        }

        return new VerifyJwtWithKeySetQuery(
            $token,
            $jwkSet,
            $type,
            self::option($input, 'iss'),
            self::option($input, 'aud'),
            self::isExpirationRequired($input),
            $leeway,
        );
    }

    /**
     * @return string|null the value of the option, null when it is absent or given without a value
     */
    private static function option(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return \is_string($value) ? $value : null;
    }

    /**
     * Whether the expectation `$name` is given, or its dispensation `no-$name`, but not both.
     */
    private static function isGivenOrDispensed(InputInterface $input, string $name): bool
    {
        return \is_string($input->getOption($name)) !== $input->getOption('no-' . $name);
    }

    private static function isExpirationRequired(InputInterface $input): bool
    {
        return $input->getOption('no-exp') !== true;
    }

    /**
     * @return int|false the leeway given, the default one when none is given, or false when it is not an integer
     */
    private static function leeway(?string $leeway): int|false
    {
        return $leeway === null ? VerifyJwtQuery::DEFAULT_LEEWAY : filter_var($leeway, \FILTER_VALIDATE_INT);
    }

    /**
     * @return string|null the content of the file, or null when it cannot be read
     */
    private static function readFile(?string $path): ?string
    {
        // `is_file` first: `file_get_contents('')` throws a `ValueError`.
        $content = $path !== null && is_file($path) ? @file_get_contents($path) : false;

        return $content === false ? null : $content;
    }

    /**
     * Writes the reason and the message of a refusal on the error output, and nothing on the standard output.
     */
    private static function refuse(OutputInterface $output, string $reason, string $message): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $errorOutput->writeln($reason . ': ' . $message, OutputInterface::OUTPUT_RAW);

        return Command::FAILURE;
    }
}
