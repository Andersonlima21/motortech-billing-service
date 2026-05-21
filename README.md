# MotorTech Billing Service

> Microsservico responsavel por **Orcamento + Pagamento** do sistema MotorTech.
> Banco: **MongoDB** (NoSQL). Mensageria: **RabbitMQ**. Pagamento: **Mercado Pago** (sandbox/prod).

## Responsabilidades

- Receber comandos de criacao de orcamento da Saga (`saga.budget.create`).
- Criar `preference` no Mercado Pago para Checkout Pro.
- Persistir orcamentos e pagamentos como documentos no MongoDB.
- Receber webhooks do Mercado Pago e atualizar status de pagamento.
- Publicar eventos no exchange `motortech.saga` (`saga.budget.created`, `saga.payment.confirmed`, etc.).
- Suportar compensacao (`saga.payment.refund`) com chamada real de refund no MP.

## Arquitetura

```mermaid
graph LR
    OS[OS Service<br/>Saga Orchestrator] -- saga.budget.create --> RMQ((RabbitMQ))
    RMQ -- billing.commands queue --> Billing[Billing Service]
    Billing -- Checkout Pro --> MP[Mercado Pago]
    MP -- webhook --> Billing
    Billing -- saga.budget.created<br/>saga.payment.confirmed --> RMQ
    Billing --> Mongo[(MongoDB)]
```

## Tecnologias

- PHP 8.2 + Laravel 12 (slim)
- MongoDB 7 via `mongodb/laravel-mongodb`
- RabbitMQ via `php-amqplib/php-amqplib`
- Mercado Pago via `mercadopago/dx-php` + cliente HTTP proprio (`Integrations/MercadoPago/MercadoPagoClient`)
- Pest 3 + PHPUnit 11 (BDD em `tests/Feature/FluxoCompletoBillingTest.php`)
- Docker / Kubernetes / GitHub Actions / SonarCloud

## Endpoints

| Metodo | Rota | Descricao |
|--------|------|-----------|
| GET    | /api/health | Health check (mongo + mp + rabbitmq) |
| GET    | /api/billing/orcamento | Lista orcamentos (?status=...) |
| POST   | /api/billing/orcamento | Cria orcamento (uso interno/teste) |
| GET    | /api/billing/orcamento/{id} | Detalhe |
| GET    | /api/billing/orcamento/os/{osId} | Ultimo orcamento da OS |
| POST   | /api/webhooks/mercadopago | Webhook MP (notificacao de pagamento) |

## Comandos Saga (consumidor RabbitMQ)

Exchange: `motortech.saga` (topic). Queue: `billing.commands`.

| Routing key (consumida) | Acao |
|-------------------------|------|
| `saga.budget.create`    | Cria orcamento + preference MP |
| `saga.budget.cancel`    | Compensa: cancela orcamento |
| `saga.payment.refund`   | Compensa: reembolsa pagamento no MP |

| Routing key (publicada) | Significado |
|-------------------------|-------------|
| `saga.budget.created`   | Orcamento criado, init_point disponivel |
| `saga.payment.confirmed`| Pagamento aprovado pelo MP |
| `saga.budget.canceled`  | Orcamento cancelado (compensacao concluida) |
| `saga.payment.refunded` | Refund concluido no MP |
| `saga.budget.failed`    | Falha ao criar orcamento (saga deve compensar) |
| `saga.payment.failed`   | Pagamento rejeitado pelo MP |

## Execucao local

Sob o `docker-compose` raiz do projeto (veja `motortech-app/../docker-compose.yml`).
Tambem da pra rodar isolado:

```bash
cp .env.example .env
docker compose -f ../docker-compose.yml up -d mongodb rabbitmq billing-app billing-nginx
php artisan key:generate
```

API: http://localhost:8081  (via nginx).
RabbitMQ UI: http://localhost:15672 (motortech / motortech123).
Mongo Express: http://localhost:8083 (se subido pelo compose raiz).

### Consumir comandos da Saga

```bash
docker exec -it billing-app php artisan rabbitmq:consume
```

## Testes

```bash
# Unit + Feature
docker exec -it billing-app vendor/bin/phpunit --testdox

# Cobertura (gera coverage.xml + coverage-html)
docker exec -it billing-app vendor/bin/phpunit --coverage-clover coverage.xml --coverage-html coverage-html
```

**Cobertura alvo: >= 80%** (verificada no CI).

### BDD

`tests/Feature/FluxoCompletoBillingTest.php` cobre 3 cenarios (em estilo Gherkin nos coments):
1. Criar orcamento via comando saga
2. Confirmar pagamento via webhook MP
3. Compensar (refund)

## CI/CD

| Workflow | Trigger | Acao |
|----------|---------|------|
| `ci.yml` | PR / push main | Tests + coverage + Sonar + Pint |
| `deploy-hml.yml` | push em `homologation` | Build -> ECR -> Deploy EKS HML |
| `deploy-prod.yml` | push em `production` | Build -> ECR -> Deploy EKS PROD |

## Mercado Pago (sandbox)

1. Crie uma conta em https://www.mercadopago.com.br/developers/panel.
2. Em "Suas integracoes" crie um app de teste e copie `Access Token` + `Public Key` de **sandbox**.
3. Configure o webhook em "Notificacoes -> Webhooks" apontando para `https://<seu-host>/api/webhooks/mercadopago`.
4. Coloque os valores em `.env` (`MP_ACCESS_TOKEN`, `MP_PUBLIC_KEY`, `MP_WEBHOOK_SECRET`).

Em ambiente local sem URL publica, use o **ngrok** para expor o webhook:
```bash
ngrok http 8081
# Atualize MP_NOTIFICATION_URL com a URL ngrok no .env e no painel MP.
```

## Variaveis de ambiente

Veja `.env.example` para a lista completa. Em K8s, as sensiveis ficam em `billing-secret` (Sealed/External Secret recomendado).
