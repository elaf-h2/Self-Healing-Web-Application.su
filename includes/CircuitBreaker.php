<?php

class CircuitBreaker {
    private $stateFile;
    private $failureThreshold;
    private $resetTimeout;

    public function __construct($failureThreshold = 3, $resetTimeout = 10) {
        $this->stateFile = sys_get_temp_dir() . '/circuit_breaker_state.json';
        $this->failureThreshold = $failureThreshold;
        $this->resetTimeout = $resetTimeout;
    }

    private function loadState() {
        if (!file_exists($this->stateFile)) {
            return [
                'state' => 'CLOSED',
                'failures' => 0,
                'last_failure_time' => 0
            ];
        }

        $data = json_decode(file_get_contents($this->stateFile), true);
        if (!is_array($data)) {
            return [
                'state' => 'CLOSED',
                'failures' => 0,
                'last_failure_time' => 0
            ];
        }

        return $data;
    }

    private function saveState($stateData) {
        file_put_contents($this->stateFile, json_encode($stateData));
    }

    public function allowRequest() {
        $data = $this->loadState();

        if ($data['state'] === 'CLOSED') {
            return true;
        }

        if ($data['state'] === 'OPEN') {
            if ((time() - $data['last_failure_time']) >= $this->resetTimeout) {
                $data['state'] = 'HALF-OPEN';
                $this->saveState($data);
                return true;
            }
            return false;
        }

        // HALF-OPEN allows a trial request
        return true;
    }

    public function recordSuccess() {
        $this->saveState([
            'state' => 'CLOSED',
            'failures' => 0,
            'last_failure_time' => 0
        ]);
    }

    public function recordFailure() {
        $data = $this->loadState();
        $data['failures'] = ($data['failures'] ?? 0) + 1;
        $data['last_failure_time'] = time();

        if ($data['failures'] >= $this->failureThreshold || $data['state'] === 'HALF-OPEN') {
            $data['state'] = 'OPEN';
        }

        $this->saveState($data);
    }
}