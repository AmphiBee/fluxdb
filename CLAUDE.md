# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

LudicrousDB is a WordPress database drop-in plugin that extends the standard `wpdb` class to support advanced database features including:

- Database replication and failover
- Load balancing across multiple database servers  
- Table partitioning across different datasets
- Lag threshold management for replica databases
- Network topology awareness for datacenter optimization

## Architecture

### Core Components

- `ludicrousdb.php` - Main plugin file that bootstraps LudicrousDB
- `ludicrousdb/includes/class-ludicrousdb.php` - Main LudicrousDB class extending wpdb
- `ludicrousdb/includes/functions.php` - Helper functions and constants
- `ludicrousdb/drop-ins/` - WordPress drop-in files:
  - `db.php` - Bootstrap replacement for `$wpdb` object
  - `db-error.php` - Fatal database error handler
  - `db-config.php` - Database configuration template

### Key Concepts

- **Datasets** - Logical groupings of tables that can be mirrored across servers
- **Database Servers** - Physical database connections with read/write capabilities and priorities
- **Callbacks** - Functions to dynamically determine which dataset a table belongs to
- **Lag Threshold** - Maximum acceptable replication lag before switching servers

## Development Commands

### Code Quality
```bash
# Run PHP CodeSniffer linting
composer run lint
# or
vendor/bin/phpcs . -v

# Auto-fix code style issues  
composer run format
# or
vendor/bin/phpcbf . -v
```

### Dependencies
```bash
# Install dependencies
composer install

# Update dependencies  
composer update
```

## Configuration

LudicrousDB requires configuration through the `add_database()`, `add_table()`, and `add_callback()` methods typically placed in a `db-config.php` file. The configuration defines:

1. Database server connections with host, credentials, and capabilities
2. Table-to-dataset mappings 
3. Callback functions for dynamic dataset determination
4. Replication lag detection (optional)

## Code Standards

- Follows WordPress Coding Standards with specific exclusions defined in `phpcs.xml`
- PHP 5.6+ compatibility required
- Text domain: `ludicrousdb`
- Uses WordPress-style documentation blocks

## Testing

This project does not include automated tests. Testing should be done manually in a WordPress environment with multiple database servers configured.

## Drop-in Installation

LudicrousDB functions as a WordPress drop-in plugin, meaning the `db.php` file must be copied to `wp-content/db.php` to replace the standard WordPress database layer before WordPress loads.