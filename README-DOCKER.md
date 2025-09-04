# LudicrousDB Docker Development Environment

This Docker setup provides a comprehensive development environment for LudicrousDB with support for PHP 8.2, 8.3, and 8.4, along with MySQL replication testing.

## Quick Start

```bash
# Start the development environment
make dev-start

# Run linting and compatibility checks
make lint
make compatibility

# Test on all PHP versions
make test-all

# Check database replication status
make db-status
```

## Architecture

### Services

- **php82/php83/php84**: PHP development containers for testing across versions
- **mysql-primary**: Primary MySQL server (port 3306)
- **mysql-replica**: Replica MySQL server (port 3307)
- **redis**: Redis cache server (port 6379)
- **composer**: Dependency management
- **lint/format/compatibility**: Code quality tools

### Volumes

- `mysql_primary_data`: Primary database data
- `mysql_replica_data`: Replica database data
- `redis_data`: Redis persistence

## Available Commands

### Environment Management
```bash
make build          # Build all containers
make up             # Start services
make down           # Stop services
make clean          # Remove all data and containers
```

### Development
```bash
make install        # Install Composer dependencies
make lint           # Run PHP CodeSniffer
make format         # Auto-fix code style
make compatibility  # Check PHP 8.2-8.4 compatibility
```

### Testing
```bash
make test-php82     # Test on PHP 8.2
make test-php83     # Test on PHP 8.3
make test-php84     # Test on PHP 8.4
make test-all       # Test on all PHP versions
```

### Database Operations
```bash
make db-primary     # Connect to primary database
make db-replica     # Connect to replica database
make db-status      # Show replication status
```

### Development Shells
```bash
make shell-php82    # PHP 8.2 shell
make shell-php83    # PHP 8.3 shell
make shell-php84    # PHP 8.4 shell
make shell-mysql    # MySQL shell
```

## Testing LudicrousDB

### Connection Test
```bash
docker-compose exec php82 php scripts/test-connection.php
```

This script tests:
- Basic database connectivity
- Replication lag detection
- Query distribution
- Server configuration
- Active connections

### Database Configuration

The test environment includes a sample configuration in `scripts/test-db-config.php` that demonstrates:
- Primary/replica server setup
- Lag threshold configuration
- TCP responsiveness checking
- Heartbeat monitoring

### Manual Testing

1. **Start Environment**:
   ```bash
   make dev-start
   ```

2. **Verify Replication**:
   ```bash
   make db-status
   ```

3. **Test Connections**:
   ```bash
   docker-compose exec php82 php scripts/test-connection.php
   ```

4. **Monitor Queries**:
   ```bash
   # Enable query logging in test-db-config.php
   $wpdb->save_queries = true;
   ```

## Database Schema

The test environment includes:
- `wp_posts`: Sample WordPress posts table
- `wp_users`: Sample WordPress users table  
- `heartbeat`: Replication lag detection table

## Troubleshooting

### Container Issues
```bash
# Rebuild containers
make clean && make build

# Check logs
make logs

# Check specific service
docker-compose logs mysql-primary
```

### Database Connection Issues
```bash
# Check MySQL status
docker-compose exec mysql-primary mysqladmin status

# Verify credentials
make db-primary
```

### Replication Issues
```bash
# Check replication status
make db-status

# Reset replication (if needed)
docker-compose down -v
make up
```

## Configuration Files

- `docker-compose.yml`: Main Docker Compose configuration
- `docker/php/conf.d/custom.ini`: PHP configuration
- `docker/mysql/init/01-setup-replication.sql`: MySQL initialization
- `scripts/test-db-config.php`: Sample LudicrousDB configuration
- `scripts/test-connection.php`: Connection testing script

## CI Pipeline

Run the full CI pipeline with:
```bash
make ci
```

This runs:
1. Dependency installation
2. Code linting
3. PHP compatibility checking
4. Testing on all PHP versions