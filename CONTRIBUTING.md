# Contributing to Loglytics

Thank you for considering contributing to Loglytics!

## How to Contribute

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'feat: add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

## Development Setup

```bash
# Clone your fork
git clone https://github.com/your-username/loglytics.git
cd loglytics

# Install dependencies
composer install

# Run tests (when available)
vendor/bin/phpunit
```

## Coding Standards

- Follow PSR-12 coding style
- Use strict types where possible
- Write meaningful commit messages following [Conventional Commits](https://www.conventionalcommits.org/)
- Add PHPDoc blocks for all public methods

## Reporting Issues

- Use the GitHub issue tracker
- Include Laravel version, PHP version, and package version
- Provide steps to reproduce the issue

## Pull Request Guidelines

- Update documentation if needed
- Add tests for new features
- Ensure all existing tests pass
- Keep PRs focused on a single change
