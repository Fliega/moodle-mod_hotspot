"""Shared buffer."""
import threading

lock = threading.Lock()
items = []


def produce(count):
    for number in range(count):
        with lock:
            items.append(number)


def consume():
    with lock:
        return items.pop(0) if items else None


text = "<script>alert('not run')</script>"
