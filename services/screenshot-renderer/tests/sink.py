from http.server import BaseHTTPRequestHandler, HTTPServer


class SinkHandler(BaseHTTPRequestHandler):
    def do_GET(self) -> None:
        print(f"REQUEST {self.path}", flush=True)
        body = b"private destination reached"
        self.send_response(200)
        self.send_header("Content-Type", "text/plain")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, _format: str, *_args: object) -> None:
        return


HTTPServer(("0.0.0.0", 80), SinkHandler).serve_forever()
