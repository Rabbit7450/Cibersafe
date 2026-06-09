<?php

namespace App\Services;

use App\Support\PythonCommandResolver;
use Throwable;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class NeuralThreatScoringService
{
    /**
     * @param array<string, float|int|string> $features
     * @return array<string, mixed>
     */
    public function score(array $features): array
    {
        $pythonDir = base_path('python');
        $scriptPath = $pythonDir . DIRECTORY_SEPARATOR . 'predict.py';
        $payload = json_encode($this->sanitizeFeatures($features), JSON_THROW_ON_ERROR);
        $pythonCommand = PythonCommandResolver::resolveThreatIntelCommand();
        $timeout = max(5, (int) config('services.threatintel.ml_predict_timeout_seconds', 20));

        $process = new Process(
            [...$pythonCommand, $scriptPath, '--features', $payload],
            $pythonDir
        );
        $process->setTimeout($timeout);

        try {
            $process->mustRun();
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode(trim($process->getOutput()), true, 512, JSON_THROW_ON_ERROR);
            return $this->normalizePredictionPayload($decoded);
        } catch (Throwable $exception) {
            report($exception);
            return $this->fallbackHeuristicScore($features, $exception instanceof ProcessFailedException ? $process->getErrorOutput() : null);
        }
    }

    /**
     * @param array<string, float|int|string|null> $features
     * @return array<string, float>
     */
    private function sanitizeFeatures(array $features): array
    {
        $names = [
            'entropy_norm',
            'dns_age_days_norm',
            'path_depth_norm',
            'suspicious_tld_score',
            'reputation_list_hits_norm',
        ];
        $result = [];
        foreach ($names as $name) {
            $value = (float) ($features[$name] ?? 0);
            if (! is_finite($value)) {
                $value = 0.0;
            }
            $result[$name] = max(0.0, min(1.0, $value));
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function normalizePredictionPayload(array $payload): array
    {
        $riskScore = (int) round(max(0.0, min(1.0, (float) ($payload['high_risk_probability'] ?? 0.0))) * 100);
        $riskLevel = $payload['risk_level'] ?? ($riskScore >= 75 ? 'critico' : ($riskScore >= 50 ? 'alto' : ($riskScore >= 25 ? 'medio' : 'bajo')));

        return [
            'threat_class' => (string) ($payload['threat_class'] ?? 'desconocido'),
            'threat_probabilities' => is_array($payload['threat_probabilities'] ?? null) ? $payload['threat_probabilities'] : [],
            'risk_score' => $riskScore,
            'risk_level' => (string) $riskLevel,
            'high_risk_probability' => (float) max(0.0, min(1.0, (float) ($payload['high_risk_probability'] ?? 0.0))),
            'model_loaded' => (bool) ($payload['model_loaded'] ?? false),
            'model_path' => (string) ($payload['model_path'] ?? ''),
            'fallback_used' => false,
        ];
    }

    /**
     * Fallback determinista para continuidad operativa si falla Python/modelo.
     *
     * @param array<string, float|int|string|null> $features
     * @return array<string, mixed>
     */
    private function fallbackHeuristicScore(array $features, ?string $stderr = null): array
    {
        $f = $this->sanitizeFeatures($features);
        $prob = (0.30 * $f['entropy_norm'])
            + (0.25 * $f['reputation_list_hits_norm'])
            + (0.25 * $f['suspicious_tld_score'])
            + (0.20 * $f['path_depth_norm']);
        $prob = max(0.0, min(1.0, $prob));
        $riskScore = (int) round($prob * 100);
        $riskLevel = $riskScore >= 75 ? 'critico' : ($riskScore >= 50 ? 'alto' : ($riskScore >= 25 ? 'medio' : 'bajo'));

        return [
            'threat_class' => $riskScore >= 65 ? 'phishing' : ($riskScore >= 45 ? 'scan' : 'benigno'),
            'threat_probabilities' => [
                'benigno' => max(0.0, 1.0 - $prob),
                'scan' => max(0.0, min(1.0, $prob * 0.55)),
                'phishing' => max(0.0, min(1.0, $prob * 0.70)),
                'malware' => max(0.0, min(1.0, $prob * 0.50)),
                'brute_force' => max(0.0, min(1.0, $prob * 0.45)),
            ],
            'risk_score' => $riskScore,
            'risk_level' => $riskLevel,
            'high_risk_probability' => $prob,
            'model_loaded' => false,
            'model_path' => '',
            'fallback_used' => true,
            'fallback_reason' => $stderr ? mb_substr(trim($stderr), 0, 400) : 'python_process_error',
        ];
    }
}
