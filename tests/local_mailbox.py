"""Loopback-only TLS mailbox for exercising Kumo's real SMTP client."""
import email
from email import policy
import os
from pathlib import Path
import secrets
import socketserver
import ssl
import subprocess
import threading


def start_mailbox(directory):
    directory = Path(directory)
    certificate = directory / "mail.pem"
    key = directory / "mail.key"
    message_file = directory / "message.html"
    openssl = os.environ.get("KUMO_TEST_OPENSSL", "C:/xampp/apache/bin/openssl.exe")
    config = os.environ.get("KUMO_TEST_OPENSSL_CONFIG", "C:/xampp/apache/conf/openssl.cnf")
    subprocess.run([openssl, "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-days", "1",
                    "-config", config, "-subj", "/CN=localhost", "-addext", "subjectAltName=IP:127.0.0.1",
                    "-keyout", key, "-out", certificate], check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    tls.load_cert_chain(certificate, key)

    class MailHandler(socketserver.StreamRequestHandler):
        def handle(self):
            def reply(text):
                self.wfile.write((text + "\r\n").encode())
            reply("220 Kumo local test mailbox")
            while line := self.rfile.readline():
                verb = line.split(maxsplit=1)[0].upper()
                if verb == b"AUTH":
                    reply("334 VXNlcm5hbWU6")
                    self.rfile.readline()
                    reply("334 UGFzc3dvcmQ6")
                    self.rfile.readline()
                    reply("235 OK")
                elif verb == b"DATA":
                    reply("354 End with dot")
                    lines = []
                    while True:
                        part = self.rfile.readline()
                        if part == b".\r\n":
                            break
                        if not part:
                            return
                        lines.append(part)
                    msg = email.message_from_bytes(b"".join(lines), policy=policy.default)
                    message_file.write_text(msg.get_content(), encoding="utf-8")
                    reply("250 Captured locally")
                elif verb == b"QUIT":
                    reply("221 Bye")
                    return
                else:
                    reply("250 OK")

    server = socketserver.ThreadingTCPServer(("127.0.0.1", 465), MailHandler)
    server.socket = tls.wrap_socket(server.socket, server_side=True)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    config_env = dict(KUMO_SMTP_HOST="127.0.0.1", KUMO_SMTP_PORT="465",
                      KUMO_SMTP_ENCRYPTION="ssl", KUMO_SMTP_USERNAME="fixture",
                      KUMO_SMTP_PASSWORD=secrets.token_hex(16), KUMO_MAIL_FROM="kumo@example.test",
                      KUMO_TEST_MAIL_FILE=str(message_file))
    return server, certificate, config_env
