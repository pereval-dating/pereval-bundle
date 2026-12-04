# Contributing

Run Composer validation and the kernel tests before submitting a pull request.

```sh
composer validate --strict
composer install
composer test
```

To exercise the optional profiler, install symfony/web-profiler-bundle as a
development dependency on a compatible PHP version. Keep tests offline with
synthetic payloads. Do not include credentials or personal data in issues or logs.
