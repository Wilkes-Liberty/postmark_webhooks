#!/usr/bin/env python3
"""Write the disposable Composer fixture used by GitHub Actions."""

import json
import os
from pathlib import Path

core = os.environ['DRUPAL_CONSTRAINT']
audit_block = os.environ.get('AUDIT_BLOCK_INSECURE', 'true').lower() in ('1', 'true', 'yes')
manifest = {
    'name': 'test/postmark-compatibility',
    'repositories': [{'type': 'composer', 'url': 'https://packages.drupal.org/8'}],
    'require': {
        'composer/installers': '^2',
        'drush/drush': '^13',
        # Not drupal/core-recommended: it pins masterminds/html5 to 2.12,
        # which Composer blocks over security advisories. drupal/core accepts
        # the fixed releases. Restore it once core-recommended does too (#61).
        'drupal/core': core,
        'drupal/core-composer-scaffold': core,
        'drupal/core-dev': core,
    },
    'config': {
        'allow-plugins': {
            'composer/installers': True,
            'drupal/core-composer-scaffold': True,
            'symfony/runtime': True,
            'phpstan/extension-installer': True,
            'dealerdirect/phpcodesniffer-composer-installer': True,
        },
    },
    'extra': {
        'installer-paths': {
            'web/core': ['type:drupal-core'],
            'web/modules/contrib/{$name}': ['type:drupal-module'],
        },
        'drupal-scaffold': {'locations': {'web-root': 'web/'}},
    },
}
if not audit_block:
    # Kept for disposable fixtures that must install an insecure core
    # minor. Supported-branch jobs keep Composer's default block.
    manifest['config']['audit'] = {'block-insecure': False}
if os.environ.get('MAILER_CONSTRAINT'):
    manifest['require']['drupal/symfony_mailer'] = os.environ['MAILER_CONSTRAINT']
if os.environ.get('MCP_TOOLS', '').lower() in ('1', 'true', 'yes'):
    # Optional postmark_webhooks_mcp submodule only. Tool API has beta
    # releases; the suffix admits beta for that package alone.
    manifest['require']['drupal/mcp_sentinel'] = '^2.22'
    manifest['require']['drupal/tool'] = '^1.0.0-beta8'
target = Path(os.environ.get('POSTMARK_CI_DIR', '/tmp/postmark-ci'))
target.mkdir(parents=True, exist_ok=True)
(target / 'composer.json').write_text(json.dumps(manifest))
