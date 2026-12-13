Feature: Benchmark spike delays

  Stands in for the Behat suite of a large project, 1 scenario per
  container profile.

  Scenario: Benchmark delay on the first container
    Given the benchmark delay "BENCH_BEHAT_P0_SECONDS" passes

  @p1
  Scenario: Benchmark delay on the second container
    Given the benchmark delay "BENCH_BEHAT_P1_SECONDS" passes
