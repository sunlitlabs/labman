<?php

namespace App\Mcp;

use App\Models\ApiToken;
use App\Support\Access;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool as McpTool;
use Throwable;

/**
 * One LabMan tool definition (App\Mcp\Tool) served through laravel/mcp. The tool keeps its own
 * JSON schema, scope check and handler; this class only maps them onto the package.
 */
final class ToolAdapter extends McpTool
{
    /** @param bool $personal served on the personal address: reading only, limited to what the person can open */
    public function __construct(private readonly Tool $tool, private readonly bool $personal = false) {}

    public function name(): string
    {
        return $this->tool->name;
    }

    public function title(): string
    {
        return $this->tool->title;
    }

    public function description(): string
    {
        return $this->tool->description;
    }

    public function shouldRegister(Request $request): bool
    {
        $context = McpContext::for($request->user());

        if ($context === null) {
            return false;
        }

        if ($this->personal) {
            return $this->tool->isPersonal()
                && ($this->tool->screens === [] || collect($this->tool->screens)->contains(fn (string $screen) => Access::allows($context->actor(), $screen)));
        }

        return $this->tool->isPersonal() || $context->canWrite();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->mergeMeta($this->tool->describe());
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $ctx = McpContext::for($request->user());
        $tool = $this->tool;

        if ($ctx === null || ($this->personal && ! $this->shouldRegister($request))) {
            return Response::error('Sign in required.');
        }

        if ($tool->scope !== ApiToken::SCOPE_READ && ! $ctx->canWrite()) {
            return Response::error("This connection is read-only and cannot call '{$tool->name}'. Use an API token with system access, or connect as an admin.");
        }

        $args = $request->all();

        $unknown = array_diff(array_keys($args), array_keys($tool->properties));
        if ($unknown) {
            return Response::error('Unknown argument(s): '.implode(', ', $unknown).'. Allowed: '.implode(', ', array_keys($tool->properties)));
        }
        $missing = array_diff($tool->required, array_keys($args));
        if ($missing) {
            return Response::error('Missing required argument(s): '.implode(', ', $missing));
        }

        try {
            $out = ($tool->handler)($args, $ctx);
        } catch (ValidationException $e) {
            return Response::error("Validation failed:\n- ".implode("\n- ", $e->validator->errors()->all()));
        } catch (ToolException $e) {
            return Response::error($e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return Response::error('The tool failed unexpectedly. Check the LabMan logs.');
        }

        // Structured content must be a non-empty JSON object; anything else goes out as plain JSON text.
        $out = json_decode(json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);

        return is_array($out) && $out !== [] && ! array_is_list($out)
            ? Response::structured($out)
            : Response::json($out);
    }
}
