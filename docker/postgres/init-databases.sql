SELECT 'CREATE DATABASE financial_posting_testing'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'financial_posting_testing')\gexec
